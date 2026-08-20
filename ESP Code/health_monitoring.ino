#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <Wire.h>
#include <Adafruit_MLX90614.h>
#include "MAX30105.h"
#include "spo2_algorithm.h"
#include <DHT.h>

// Timer variables
unsigned long lastTemp = 0;
unsigned long lastPulse = 0;
unsigned long lastDHT = 0;
unsigned long lastGas = 0;
unsigned long lastHTTP = 0;
String cr;

#include <LiquidCrystal_I2C.h>

LiquidCrystal_I2C lcd(0x27, 16, 2);   // change to 0x3F if not detected

#define MPU6050_ADDR 0x68
#define ACCEL_XOUT_H 0x3B
#define PWR_MGMT_1   0x6B

// Core physics thresholds (STRICTER)
const float FREE_FALL_THRESHOLD    = 1.0;   
const float IMPACT_THRESHOLD       = 1.6;   
const float ANGLE_CHANGE_THRESHOLD = 30.0; 
const float ANGLE_LYING_THRESHOLD  = 45.0; 
const float GYRO_IMPACT_THRESHOLD  = 80.0; 
const float SLOW_FAINT_ANGLE_RATE  = 20.0;  

// Activity-discrimination thresholds (STRICTER) 
const float MIN_JERK_FOR_FALL = 2.2;              
const unsigned long MAX_FALL_TRANSITION_MS = 2500; 
const float MID_RANGE_JERK_MULTIPLIER = 1.15;     

float STILLNESS_VARIANCE_THRESHOLD = 0.15;  


const float AXIS_DOMINANCE_THRESHOLD = 0.72;

//  Walking / exercise (periodic motion) rejection 
const int   WALK_PEAK_COUNT_TRIGGER = 4;
const unsigned long WALK_WINDOW_MS  = 2500;
const float WALK_PEAK_THRESHOLD     = 1.20; 
const unsigned long WALK_PERIOD_MIN_MS = 200;
const unsigned long WALK_PERIOD_MAX_MS = 1000;

// Post-fall stillness confirmation
const unsigned long STILLNESS_CONFIRM_MS = 800; 

// Auto re-arm after confirmed fall
const unsigned long REARM_DELAY_MS = 10000;

// State Machine 
enum State { NORMAL, SUSPECT, IMPACT, CHECKING, FALLEN, COOLDOWN };
State currentState = NORMAL;

int16_t ax, ay, az, gx, gy, gz;
float ax_g, ay_g, az_g;
float magnitude = 0.0;
float magnitudeFiltered = 0.0;
float prevMagnitudeFiltered = 1.0;
float jerk = 0.0;
float peakJerkSinceOnset = 0.0;
float gyroMagnitude = 0.0;
float angleChange = 0.0;

// per-axis jerk tracking for onset-window axis-dominance check
float prevAxG = 0, prevAyG = 0, prevAzG = 0;
float peakJerkX = 0, peakJerkY = 0, peakJerkZ = 0;

float baseVecX = 0, baseVecY = 0, baseVecZ = 1.0;

unsigned long lastTime = 0;
float dt = 0.0;

unsigned long motionOnsetTime = 0;
bool onsetActive = false;

unsigned long freeFallStartTime = 0;
unsigned long impactTime = 0;
unsigned long stillnessStartTime = 0;
bool freeFallDetected = false;
bool impactDetected = false;

// cooldown/re-arm timer
unsigned long fallConfirmedTime = 0;

float stillnessBuffer[50];
int bufferIndex = 0;
bool bufferFull = false;

unsigned long peakTimestamps[10];
int peakWriteIdx = 0;
unsigned long lastPeakTime = 0;
bool aboveWalkPeak = false;

unsigned long lastLcdUpdate = 0;
bool fallFlashState = false;
unsigned long lastFlash = 0;

// case/reason message shown on LCD for every outcome
String lastEventMessage = "";
unsigned long lastEventMsgTime = 0;
const unsigned long EVENT_MSG_DISPLAY_MS = 2000; 

void showEvent(String msg) {
  lastEventMessage = msg;
  lastEventMsgTime = millis();
  Serial.println(msg);
}

// MPU6050 I2C

void MPU6050_Init() {
  Wire.beginTransmission(MPU6050_ADDR);
  Wire.write(PWR_MGMT_1);
  Wire.write(0x00);
  Wire.endTransmission(true);
  delay(100);

  Wire.beginTransmission(MPU6050_ADDR);
  Wire.write(0x1C);
  Wire.write(0x18);
  Wire.endTransmission(true);

  Wire.beginTransmission(MPU6050_ADDR);
  Wire.write(0x1B);
  Wire.write(0x18);
  Wire.endTransmission(true);
}

void MPU6050_Read() {
  Wire.beginTransmission(MPU6050_ADDR);
  Wire.write(ACCEL_XOUT_H);
  Wire.endTransmission(false);
  Wire.requestFrom(MPU6050_ADDR, 14, true);

  ax = Wire.read() << 8 | Wire.read();
  ay = Wire.read() << 8 | Wire.read();
  az = Wire.read() << 8 | Wire.read();
  Wire.read(); Wire.read();
  gx = Wire.read() << 8 | Wire.read();
  gy = Wire.read() << 8 | Wire.read();
  gz = Wire.read() << 8 | Wire.read();
}

//  Calculations 

void getNormalizedVector(float &vx, float &vy, float &vz, float &mag) {
  ax_g = ax / 16384.0;
  ay_g = ay / 16384.0;
  az_g = az / 16384.0;
  mag = sqrt(ax_g * ax_g + ay_g * ay_g + az_g * az_g);
  if (mag < 0.0001) { vx = 0; vy = 0; vz = 1; return; }
  vx = ax_g / mag;
  vy = ay_g / mag;
  vz = az_g / mag;
}

float calculate3DOrientationChange(float vx, float vy, float vz) {
  float dot = vx * baseVecX + vy * baseVecY + vz * baseVecZ;
  dot = constrain(dot, -1.0, 1.0);
  return acos(dot) * 180.0 / PI;
}

float calculateGyroMagnitude() {
  float gx_dps = gx / 16.4;
  float gy_dps = gy / 16.4;
  float gz_dps = gz / 16.4;
  return sqrt(gx_dps * gx_dps + gy_dps * gy_dps + gz_dps * gz_dps);
}

void updateStillnessBuffer(float mag) {
  stillnessBuffer[bufferIndex] = mag;
  bufferIndex = (bufferIndex + 1) % 50;
  if (bufferIndex == 0) bufferFull = true;
}

float getVariance() {
  int count = bufferFull ? 50 : bufferIndex;
  if (count < 10) return 999.0;
  float mean = 0;
  for (int i = 0; i < count; i++) mean += stillnessBuffer[i];
  mean /= count;
  float var = 0;
  for (int i = 0; i < count; i++) {
    float diff = stillnessBuffer[i] - mean;
    var += diff * diff;
  }
  return var / count;
}

bool isRhythmicActivity() {
  unsigned long now = millis();
  int regularPeaks = 0;
  for (int i = 0; i < 10; i++) {
    if (peakTimestamps[i] != 0 && (now - peakTimestamps[i]) < WALK_WINDOW_MS) {
      regularPeaks++;
    }
  }
  return regularPeaks >= WALK_PEAK_COUNT_TRIGGER;
}

void recordPeakIfRhythmic(float mag) {
  unsigned long now = millis();
  if (mag > WALK_PEAK_THRESHOLD && !aboveWalkPeak) {
    aboveWalkPeak = true;
    unsigned long gap = now - lastPeakTime;
    if (gap >= WALK_PERIOD_MIN_MS && gap <= WALK_PERIOD_MAX_MS) {
      peakTimestamps[peakWriteIdx] = now;
      peakWriteIdx = (peakWriteIdx + 1) % 10;
    }
    lastPeakTime = now;
  } else if (mag < WALK_PEAK_THRESHOLD - 0.1) {
    aboveWalkPeak = false;
  }
}

void resetDetectors() {
  freeFallDetected = false;
  impactDetected = false;
  freeFallStartTime = 0;
  impactTime = 0;
  stillnessStartTime = 0;
  bufferIndex = 0;
  bufferFull = false;
  onsetActive = false;
  motionOnsetTime = 0;
  peakJerkSinceOnset = 0.0;
  peakJerkX = 0.0;
  peakJerkY = 0.0;
  peakJerkZ = 0.0;
}

// returns true if the current onset's motion was dominated by a
// single axis (characteristic of a controlled arm/hand swing) rather
// than spread across multiple axes (characteristic of an uncontrolled
// body fall being transmitted through the wrist).
bool isSingleAxisDominant() {
  float total = peakJerkX + peakJerkY + peakJerkZ + 0.0001;
  float maxAxis = max(peakJerkX, max(peakJerkY, peakJerkZ));
  float dominance = maxAxis / total;

  Serial.print("Axis check -> X:");
  Serial.print(peakJerkX, 2);
  Serial.print(" Y:");
  Serial.print(peakJerkY, 2);
  Serial.print(" Z:");
  Serial.print(peakJerkZ, 2);
  Serial.print(" dominance:");
  Serial.println(dominance, 2);

  return dominance > AXIS_DOMINANCE_THRESHOLD;
}

bool isUncontrolledFall() {
  unsigned long transitionDuration = millis() - motionOnsetTime;

  float requiredJerk = MIN_JERK_FOR_FALL;
  if (angleChange < ANGLE_LYING_THRESHOLD) {
    requiredJerk = MIN_JERK_FOR_FALL * MID_RANGE_JERK_MULTIPLIER;
  }

  bool fastEnough = transitionDuration <= MAX_FALL_TRANSITION_MS;
  bool jerkEnough  = peakJerkSinceOnset >= requiredJerk;
  bool multiAxis   = !isSingleAxisDominant();

  Serial.print("Fall check -> duration:");
  Serial.print(transitionDuration);
  Serial.print("ms peakJerk:");
  Serial.print(peakJerkSinceOnset);
  Serial.print(" required:");
  Serial.print(requiredJerk);
  Serial.print(" fastEnough:");
  Serial.print(fastEnough);
  Serial.print(" jerkEnough:");
  Serial.print(jerkEnough);
  Serial.print(" multiAxis:");
  Serial.println(multiAxis);

  return fastEnough && jerkEnough && multiAxis;
}

void calibrateNoiseFloor() {
  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("Calibrating...");
  lcd.setCursor(0, 1);
  lcd.print("Keep wrist still");

  float samples[100];
  for (int i = 0; i < 100; i++) {
    MPU6050_Read();
    float vx, vy, vz, mag;
    getNormalizedVector(vx, vy, vz, mag);
    samples[i] = mag;
    delay(20);
  }
  float mean = 0;
  for (int i = 0; i < 100; i++) mean += samples[i];
  mean /= 100.0;
  float var = 0;
  for (int i = 0; i < 100; i++) {
    float d = samples[i] - mean;
    var += d * d;
  }
  var /= 100.0;

  STILLNESS_VARIANCE_THRESHOLD = max(var * 6.0f, 0.12f);

  MPU6050_Read();
  float bmag;
  getNormalizedVector(baseVecX, baseVecY, baseVecZ, bmag);

  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("Calib done!");
  lcd.setCursor(0, 1);
  lcd.print("Thr=");
  lcd.print(STILLNESS_VARIANCE_THRESHOLD, 3);
  delay(1500);
}

//  Display

String stateName(State s) {
  switch (s) {
    case NORMAL:   return "Normal";
    case SUSPECT:  return "Suspect";
    case IMPACT:   return "Impact";
    case CHECKING: return "Checking";
    case FALLEN:   return "FALL!";
    case COOLDOWN: return "Cooldown";
  }
  return "?";
}

void updateLCD() {
  if (currentState == FALLEN) {
    if (millis() - lastFlash > 500) {
      lastFlash = millis();
      fallFlashState = !fallFlashState;
      lcd.clear();
      if (fallFlashState) {
        lcd.setCursor(0, 0);
        lcd.print("!! FALL ALERT !!");
        lcd.setCursor(0, 1);
        lcd.print("Sending help...");
      } else {
        lcd.setCursor(0, 0);
        lcd.print("!! FALL ALERT !!");
        lcd.setCursor(0, 1);
        lcd.print("Ang:");
        lcd.print((int)angleChange);
        lcd.print(" Mag:");
        lcd.print(magnitudeFiltered, 1);
      }
    }
    return;
  }

  // show the last event/rejection reason for a couple seconds so
  // every case is visible on the LCD, not just successful falls
  if (lastEventMessage != "" && millis() - lastEventMsgTime < EVENT_MSG_DISPLAY_MS) {
    lcd.setCursor(0, 0);
    lcd.print("Event:          ");
    lcd.setCursor(0, 1);
    String line = lastEventMessage;
    if (line.length() > 16) line = line.substring(0, 16);
    while (line.length() < 16) line += " ";
    lcd.print(line);
    return;
  }

  if (millis() - lastLcdUpdate < 250) return;
  lastLcdUpdate = millis();

  lcd.setCursor(0, 0);
  lcd.print("A:");
  lcd.print((int)angleChange);
  lcd.print((char)223);
  lcd.print(" M:");
  lcd.print(magnitudeFiltered, 2);
  lcd.print("g   ");

  lcd.setCursor(0, 1);
  lcd.print("St:");
  lcd.print(stateName(currentState));
  lcd.print("        ");
}


// WiFi

const char* ssid = "Student's LAB";
const char* password = "kuet@cse321";
const char* serverUrl = "http://192.168.0.105:8000/api/sensor-data";

// DHT11 settings
#define DHTPIN 14
#define DHTTYPE DHT11
#define MQ135_PIN 34

DHT dht(
  DHTPIN,
  DHTTYPE);

  float humidity;
  float temperature;
  bool fallDetected = false;
  unsigned long fallDetectedTime = 0;
const unsigned long FALL_HOLD_TIME = 10000;  

#define SDA_PIN 21
#define SCL_PIN 22

MAX30105 particleSensor;

// Buffer for SpO2 calculation

#define BUFFER_SIZE 50

uint32_t irBuffer[BUFFER_SIZE];
uint32_t redBuffer[BUFFER_SIZE];

int gasValue;


int32_t spo2;
int8_t validSPO2;

int32_t heartRate;
int8_t validHeartRate;

float bodyTemp = -1;
float ambientTemp = -1;
Adafruit_MLX90614 mlx = Adafruit_MLX90614();
bool mlxAvailable = false;

void connectWiFi() {
  if (WiFi.status() == WL_CONNECTED)
    return;

  Serial.print("Connecting to WiFi");

  WiFi.begin(ssid, password);

  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }

  Serial.println();
  Serial.println("WiFi Connected");
  Serial.print("IP Address: ");
  Serial.println(WiFi.localIP());
}

void body_temp_int() {


  Serial.println("Initializing MLX90614...");

  if (mlx.begin()) {
    mlxAvailable = true;
    Serial.println("MLX90614 detected.");
  } else {
    Serial.println("MLX90614 NOT FOUND!");
    mlxAvailable = false;
  }

  connectWiFi();

  randomSeed(micros());
}

void pulse_oxi_int() {

  Serial.println("MAX30102 Test");
  // Initialize sensor
  if (!particleSensor.begin(Wire, I2C_SPEED_FAST)) {
    Serial.println("MAX30102 NOT FOUND");
    while (1);
  }

  Serial.println("MAX30102 FOUND");
  // Sensor configuration
  particleSensor.setup(60, 4, 2, 100, 411, 4096);
  // Turn off green LED
  particleSensor.setPulseAmplitudeGreen(0);
}

void body_Temp() {
  if (mlxAvailable) {
    Wire.setClock(100000);   // MLX90614 needs ≤100kHz — force it before every read

    float rawObj = mlx.readObjectTempC();
    float rawAmb = mlx.readAmbientTempC();

    Serial.print("RAW object temp: "); Serial.println(rawObj);
    Serial.print("RAW ambient temp: "); Serial.println(rawAmb);

    bodyTemp = rawObj;
    ambientTemp = rawAmb;

    if (isnan(bodyTemp) || bodyTemp < 20 || bodyTemp > 60)
      bodyTemp = -10;
    if (isnan(ambientTemp))
      ambientTemp = -10;

    Wire.setClock(400000);   // restore speed for MAX30105 before pulse_oxi() runs
  } else {
    Serial.println("mlxAvailable is FALSE — sensor never initialized!");
  }
}

void pulse_oxi() {

  Serial.println("Place finger...");
  // Collect 100 samples
  for (int i = 0; i < BUFFER_SIZE; i++) {
    while (!particleSensor.available()) {
      particleSensor.check();
    }
    redBuffer[i] = particleSensor.getRed();
    irBuffer[i] = particleSensor.getIR();
    particleSensor.nextSample();
  }
  maxim_heart_rate_and_oxygen_saturation(irBuffer, BUFFER_SIZE, redBuffer, &spo2, &validSPO2, &heartRate, &validHeartRate);
  Serial.println("---------------------");

  if (validHeartRate) {
    Serial.print("Heart Rate: ");
    Serial.print(heartRate);
    Serial.println(" BPM");
  } else {
    Serial.println("Heart Rate invalid");
    heartRate = -1;
  }
  if (validSPO2) {
    Serial.print("SpO2: ");
    Serial.print(spo2);
    Serial.println(" %");
  } else {
    Serial.println("SpO2 invalid");
    spo2 = -1;
  }
  Serial.println("---------------------");
  delay(1000);
}

void humidity_sen(){
    // Read humidity
  humidity = dht.readHumidity();
  // Read temperature
  temperature = dht.readTemperature();
  // Check reading error
  if (isnan(humidity) || isnan(temperature)) {
    Serial.println("Failed to read DHT11 sensor!");
    delay(2000);
    return;
  }
  Serial.println("---------------------");
  Serial.print("Temperature: ");
  Serial.print(temperature);
  Serial.println(" °C");
  Serial.print("Humidity: ");
  Serial.print(humidity);
  Serial.println(" %");
  Serial.println("---------------------");
  delay(2000);
}

void fall(){
unsigned long now = micros();
  MPU6050_Read();

  dt = (now - lastTime) / 1000000.0;
  if (dt > 0.05) dt = 0.05;
  lastTime = now;

  float vx, vy, vz, rawMag;
  getNormalizedVector(vx, vy, vz, rawMag);
  magnitude = rawMag;

  prevMagnitudeFiltered = magnitudeFiltered;
  magnitudeFiltered = 0.7 * magnitudeFiltered + 0.3 * magnitude;

  jerk = fabs(magnitudeFiltered - prevMagnitudeFiltered) / max(dt, 0.001f);

  // per-axis jerk (raw g values, not the combined/filtered magnitude)
  float jerkX = fabs(ax_g - prevAxG) / max(dt, 0.001f);
  float jerkY = fabs(ay_g - prevAyG) / max(dt, 0.001f);
  float jerkZ = fabs(az_g - prevAzG) / max(dt, 0.001f);
  prevAxG = ax_g;
  prevAyG = ay_g;
  prevAzG = az_g;

  angleChange = calculate3DOrientationChange(vx, vy, vz);
  gyroMagnitude = calculateGyroMagnitude();

  updateStillnessBuffer(magnitudeFiltered);
  float variance = getVariance();
  recordPeakIfRhythmic(magnitudeFiltered);

  if (onsetActive) {
    if (jerk > peakJerkSinceOnset) peakJerkSinceOnset = jerk;
    if (jerkX > peakJerkX) peakJerkX = jerkX;
    if (jerkY > peakJerkY) peakJerkY = jerkY;
    if (jerkZ > peakJerkZ) peakJerkZ = jerkZ;
  }

  //State Machine
  switch (currentState) {

    case NORMAL:
      if (variance < STILLNESS_VARIANCE_THRESHOLD && angleChange < 20.0) {
        baseVecX = 0.995 * baseVecX + 0.005 * vx;
        baseVecY = 0.995 * baseVecY + 0.005 * vy;
        baseVecZ = 0.995 * baseVecZ + 0.005 * vz;
        float norm = sqrt(baseVecX*baseVecX + baseVecY*baseVecY + baseVecZ*baseVecZ);
        if (norm > 0.0001) { baseVecX /= norm; baseVecY /= norm; baseVecZ /= norm; }
      }

      if (isRhythmicActivity()) {
        if (freeFallDetected || onsetActive) {
          showEvent("Not fall: walk");
        }
        freeFallDetected = false;
        onsetActive = false;
        break;
      }

      if (magnitudeFiltered < FREE_FALL_THRESHOLD) {
        if (!freeFallDetected) {
          freeFallStartTime = millis();
          freeFallDetected = true;
          if (!onsetActive) {
            onsetActive = true;
            motionOnsetTime = millis();
            peakJerkSinceOnset = jerk;
            peakJerkX = jerkX; peakJerkY = jerkY; peakJerkZ = jerkZ;
          }
        }
        if (millis() - freeFallStartTime > 80) {
          currentState = SUSPECT;
          showEvent("Suspect: freefall");
        }
      } else {
        freeFallDetected = false;
      }

      if (angleChange > ANGLE_CHANGE_THRESHOLD && !freeFallDetected) {
        if (angleChange / max(dt, 0.001f) > SLOW_FAINT_ANGLE_RATE) {
          if (!onsetActive) {
            onsetActive = true;
            motionOnsetTime = millis();
            peakJerkX = jerkX; peakJerkY = jerkY; peakJerkZ = jerkZ;
          }
          currentState = SUSPECT;
          freeFallStartTime = millis();
          showEvent("Suspect: tilt");
        }
      }
      break;


    case SUSPECT:
      if (magnitudeFiltered > IMPACT_THRESHOLD && gyroMagnitude > GYRO_IMPACT_THRESHOLD) {
        impactDetected = true;
        impactTime = millis();
        currentState = IMPACT;
        showEvent("Impact confirmed");
      } else if (magnitudeFiltered > IMPACT_THRESHOLD && gyroMagnitude <= GYRO_IMPACT_THRESHOLD) {
        showEvent("Not fall: tap/bump");
      }

      if (millis() - freeFallStartTime > 1000 && !impactDetected) {
        if (angleChange > ANGLE_CHANGE_THRESHOLD && variance < STILLNESS_VARIANCE_THRESHOLD) {
          if (isUncontrolledFall()) {
            currentState = FALLEN;
            fallConfirmedTime = millis();
            showEvent("FALLEN: slow faint");
          } else {
            showEvent(isSingleAxisDominant() ? "Not fall: swing" : "Not fall: slow move");
            resetDetectors();
            currentState = NORMAL;
          }
        } else if (angleChange < 10.0) {
          resetDetectors();
          currentState = NORMAL;
        }
      }

      if (millis() - freeFallStartTime > 2500 && !impactDetected) {
        showEvent("Not fall: timeout");
        resetDetectors();
        currentState = NORMAL;
      }
      break;


    case IMPACT:
      if (angleChange > ANGLE_CHANGE_THRESHOLD) {
        stillnessStartTime = millis();
        currentState = CHECKING;
        showEvent("Checking stillness");
      } else {
        if (millis() - impactTime > 700) {
          showEvent("Not fall: no tilt");
          resetDetectors();
          currentState = NORMAL;
        }
      }
      break;


    case CHECKING:
      if (millis() - stillnessStartTime > STILLNESS_CONFIRM_MS) {
        if (variance < STILLNESS_VARIANCE_THRESHOLD) {
          if (isUncontrolledFall()) {
            currentState = FALLEN;
            fallConfirmedTime = millis();
            showEvent("FALLEN: confirmed");
          } else {
            showEvent(isSingleAxisDominant() ? "Not fall: swing" : "Not fall: controlled");
            resetDetectors();
            currentState = NORMAL;
          }
        } else {
          showEvent("Not fall: moved");
          resetDetectors();
          currentState = NORMAL;
        }
      }
      if (angleChange < 15.0 && magnitudeFiltered > 0.8 && magnitudeFiltered < 1.2) {
        showEvent("Not fall: upright");
        resetDetectors();
        currentState = NORMAL;
      }
      break;


    case FALLEN:
      // after REARM_DELAY_MS, automatically move to COOLDOWN and then
      // reset - no need to wait for a "stood up" motion.
      if (millis() - fallConfirmedTime >= REARM_DELAY_MS) {
        currentState = COOLDOWN;
        showEvent("Re-arming...");
      }
      break;

    case COOLDOWN:
      resetDetectors();
      currentState = NORMAL;
      showEvent("Ready");
      break;
  }

  updateLCD();

  static unsigned long lastPrint = 0;
  if (millis() - lastPrint > 100) {
    lastPrint = millis();
    Serial.print(ax_g, 2); Serial.print(", ");
    Serial.print(ay_g, 2); Serial.print(", ");
    Serial.print(az_g, 2); Serial.print(", ");
    Serial.print(angleChange, 1); Serial.print(", ");
    Serial.print(magnitudeFiltered, 2); Serial.print(", ");
    Serial.print(jerk, 2); Serial.print(", ");
    Serial.print(variance, 3); Serial.print(", ");
    cr = stateName(currentState);
   Serial.println(cr);
    if(cr == "FALL!"){
      fallDetected = true;
      fallDetectedTime = millis();
      // return;
    }
  }
}

void gas_sen(){
  gasValue =analogRead(MQ135_PIN);
  Serial.print("Gas Sensor Value: ");
  Serial.println(gasValue);
  delay(1000);
}

void setup() {

  Serial.begin(115200);
  Wire.begin(SDA_PIN, SCL_PIN);
  // Wire.begin(SDA_PIN, SCL_PIN);
   Wire.setClock(100000);        // MLX90614 requires ≤100kHz
    Wire.setTimeOut(1000);        // extend clock-stretch timeout (ms) — critical on ESP32
  delay(1000);
  body_temp_int();
  pulse_oxi_int();
  dht.begin();
  pinMode(MQ135_PIN,INPUT);
    lcd.init();
  lcd.backlight();
  lcd.setCursor(0, 0);
  lcd.print("Fall Detector v6");
  lcd.setCursor(0, 1);
  lcd.print("Strict+Rearm");
  delay(1200);
  

  MPU6050_Init();
  calibrateNoiseFloor();

  Serial.println("Calibration done. Ready.");
  Serial.println("ax_g, ay_g, az_g, angle, mag, jerk, variance, state");
}




void loop() {

  unsigned long now = millis();

  connectWiFi();

  if (WiFi.status() == WL_CONNECTED) {
    // Read MLX90614
    body_Temp();
    pulse_oxi();
    humidity_sen();
    gas_sen();
    fall();
    if (fallDetected && (millis() - fallDetectedTime >= FALL_HOLD_TIME))
{
    fallDetected = false;
    Serial.println("Fall status reset.");
}

    // Dummy sensor values

    bool gasAlert = gasValue > 2000;

    // bool fanActive = random(0, 2);
    // bool windowOpen = random(0, 2);

    // Create JSON


    StaticJsonDocument<512> doc;

    doc["heart_rate"] = heartRate;
    doc["spo2"] = spo2;
    doc["body_temp"] = bodyTemp;
    doc["room_temp"] = temperature;
    doc["humidity"] = humidity;
    doc["gas_level"] = gasValue;
    doc["gas_alert"] = gasAlert;
    doc["fall_detected"] = fallDetected;
    doc["fan_active"] = fanActive;
    doc["window_open"] = windowOpen;

    String json;
    serializeJson(doc, json);

    Serial.println("----------------------------------");

    if (mlxAvailable) {
      Serial.print("Ambient Temp : ");
      Serial.print(ambientTemp);
      Serial.println(" °C");

      Serial.print("Object Temp  : ");
      Serial.print(bodyTemp);
      Serial.println(" °C");
    } else {
      Serial.println("MLX90614 not detected.");
    }

    Serial.println();
    Serial.println("JSON:");
    Serial.println(json);

    HTTPClient http;

    http.begin(serverUrl);

    http.addHeader("Content-Type", "application/json");
    http.addHeader("Accept", "application/json");

    int httpCode = http.POST(json);

    Serial.print("HTTP Status: ");
    Serial.println(httpCode);

    if (httpCode > 0) {

      Serial.println("Response:");
      Serial.println(http.getString());

    } else {

      Serial.print("POST Failed: ");
      Serial.println(http.errorToString(httpCode));
    }

    http.end();
   }

for(int i = 0;i<5000;i+=10){
  delay(10);
  fall();
}
}