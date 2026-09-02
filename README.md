# IoT-Based Smart Health Monitoring System

> **CSE 3106 – Embedded Systems & Internet of Things · Project Submission**

![Platform](https://img.shields.io/badge/MCU-ESP32-E7352C?style=flat-square&logo=espressif&logoColor=white)
![Backend](https://img.shields.io/badge/Backend-Laravel%2012-FF2D20?style=flat-square&logo=laravel&logoColor=white)
![Language](https://img.shields.io/badge/Firmware-Arduino%20C%2B%2B-00979D?style=flat-square&logo=arduino&logoColor=white)
![Database](https://img.shields.io/badge/DB-SQLite-003B57?style=flat-square&logo=sqlite&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)

---

## Table of Contents

- [Overview](#overview)
- [Key Features](#key-features)
- [System Architecture](#system-architecture)
- [Hardware Components](#hardware-components)
- [Software Stack](#software-stack)
- [Sensor Thresholds & Logic](#sensor-thresholds--logic)
- [Pin Connections](#pin-connections)
- [Project Structure](#project-structure)
- [Installation & Setup](#installation--setup)
- [API Reference](#api-reference)
- [Dashboard](#dashboard)
- [Group Members](#group-members)

---

## Overview

The **IoT-Based Smart Health Monitoring System** is a real-time wearable health monitoring solution built on the **ESP32** microcontroller. It continuously reads a patient's vital signs and environmental data — heart rate, blood oxygen (SpO₂), body temperature, room temperature, humidity, air quality, and fall events — and transmits them over Wi-Fi to a **Laravel 12** web dashboard.

The system is designed for **elderly care**, post-surgical recovery, and hospital ward monitoring. It operates autonomously, triggers visual alerts on the dashboard for dangerous conditions, and manages medication reminders with audio track support via DFPlayer.

---

## Key Features

| # | Feature | Sensor | Output |
|---|---|---|---|
| 1 | **Heart Rate** | MAX30102 | BPM with Normal / Elevated / Bradycardia / Tachycardia status |
| 2 | **Blood Oxygen (SpO₂)** | MAX30102 | % saturation with Critical / Low / Normal status |
| 3 | **Body Temperature** | MLX90614 (IR) | °C with Hypothermia / Normal / Fever / High Fever status |
| 4 | **Room Temperature** | DHT11 | °C ambient with fan control indicator |
| 5 | **Humidity** | DHT11 | % relative humidity |
| 6 | **Air Quality / Gas** | MQ-135 | ADC value with gas alert threshold at > 2000 |
| 7 | **Fall Detection** | MPU-6050 (6-axis IMU) | 6-state machine with walking rejection & auto re-arm |
| 8 | **Live Web Dashboard** | Laravel 12 + Blade | Real-time vitals, charts (last 50 readings), alert counts |
| 9 | **Medicine Reminders** | Laravel + DFPlayer | Schedule-based audio reminders with dose logging |
| 10 | **Local LCD Display** | 16×2 I²C | On-device status, fall state, angle & magnitude feedback |

---

## System Architecture

```mermaid
flowchart TD
    subgraph ESP32["ESP32 Wearable Unit"]
        MAX["MAX30102\nHR & SpO₂"]
        MLX["MLX90614\nBody Temp (IR)"]
        MPU["MPU-6050\n6-Axis IMU"]
        DHT["DHT11\nTemp & Humidity"]
        MQ["MQ-135\nAir Quality"]
        LCD["LCD 16×2\nI²C Display"]

        MAX -- I²C --> CORE
        MLX -- I²C --> CORE
        MPU -- I²C --> CORE
        DHT -- GPIO 14 --> CORE
        MQ  -- GPIO 34 ADC --> CORE
        CORE["ESP32 Core\nSensor Fusion Loop"] -- I²C --> LCD
    end

    CORE -- "HTTP POST\nJSON payload\nWi-Fi" --> API

    subgraph Laravel["Laravel 12 Backend (192.168.x.x:8000)"]
        API["POST /api/sensor-data\nSensorController"]
        DB[("SQLite\nDatabase")]
        DASH["DashboardController\nGET /dashboard"]
        MED["MedicineController\nGET /medicines"]

        API --> DB
        DB --> DASH
        DB --> MED
    end

    DASH --> UI["Blade Dashboard\nVitals · Charts · Alerts"]
    MED  --> UI2["Medicine Page\nSchedule · Logs · Audio"]
```

### Data Flow

1. ESP32 reads all sensors in a non-blocking main loop every ~5 seconds.
2. Sensor values are serialized into a JSON payload using **ArduinoJson**.
3. An **HTTP POST** request sends the payload to `POST /api/sensor-data`.
4. Laravel validates, stores the reading in **SQLite**, and updates alert counts.
5. The **Blade dashboard** displays the latest reading with color-coded health statuses.
6. The **Medicine module** checks scheduled times each loop iteration and logs announcements.

---

## Hardware Components

| # | Component | Model | Interface | Purpose |
|---|---|---|---|---|
| 1 | Microcontroller | ESP32 DevKit v1 | — | Core processing unit & Wi-Fi |
| 2 | Pulse Oximeter | MAX30102 | I²C | Heart Rate (BPM) & SpO₂ (%) |
| 3 | IR Thermometer | MLX90614 | I²C (≤100 kHz) | Non-contact body temperature |
| 4 | IMU | MPU-6050 | I²C | 6-axis accel + gyro for fall detection |
| 5 | Temp & Humidity | DHT11 | 1-Wire GPIO 14 | Ambient environment sensing |
| 6 | Gas Sensor | MQ-135 | Analog GPIO 34 | Air quality / toxic gas detection |
| 7 | LCD Display | 16×2 I²C (0x27) | I²C | Local real-time status display |
| 8 | Power | 5V USB or LiPo | — | Power for ESP32 and all sensors |

---

## Software Stack

| Layer | Technology | Version | Role |
|---|---|---|---|
| Firmware | Arduino C++ (ESP32 Arduino Core) | — | Sensor reading, fall detection, HTTP client |
| Backend | Laravel | **12.x** | REST API, business logic, routing |
| Frontend | Blade Templates + Chart.js | Built-in | Real-time dashboard & history charts |
| Database | SQLite | — | Sensor readings, medicine schedule, dose logs |
| Build | Vite | — | Frontend asset bundling |
| Lib | SparkFun MAX3010x | — | SpO₂ & heart rate algorithm |
| Lib | Adafruit MLX90614 | — | IR thermometer driver |
| Lib | Adafruit DHT | — | DHT11 / DHT22 driver |
| Lib | ArduinoJson | — | JSON serialization on ESP32 |
| Lib | LiquidCrystal_I2C | — | 16×2 I²C LCD driver |

---

## Sensor Thresholds & Logic

### Heart Rate — MAX30102

| Status | BPM Range |
|---|---|
| Low (Bradycardia) | < 60 |
| ✅ Normal | 60 – 100 |
| Elevated | 101 – 120 |
| ⚠️ High (Tachycardia) | > 120 |

### Blood Oxygen SpO₂ — MAX30102

| Status | SpO₂ Range |
|---|---|
| ✅ Normal | ≥ 95% |
| Low | 90% – 94% |
| ⚠️ Critical | < 90% |

### Body Temperature — MLX90614

| Status | Temp Range |
|---|---|
| ❄️ Hypothermia | < 35.0 °C |
| ✅ Normal | 35.0 – 37.5 °C |
| 🌡️ Fever | 37.6 – 38.5 °C |
| ⚠️ High Fever | > 38.5 °C |

### Air Quality — MQ-135

| Status | ADC Value |
|---|---|
| ✅ Normal | ≤ 2000 |
| ⚠️ Gas Alert | > 2000 |

> When `gas_alert` is `true`, the dashboard triggers a pulsing red banner, and the window/fan actuator states are set accordingly.

### Fall Detection State Machine — MPU-6050

```mermaid
stateDiagram-v2
    [*] --> NORMAL : Power-on calibration

    NORMAL --> SUSPECT : magnitude < 1.0g\nfor > 80 ms  (free-fall)
    NORMAL --> SUSPECT : angleChange > 30°\nAND rate > 20°/s (tilt-faint)

    SUSPECT --> IMPACT    : magnitude > 1.6g\nAND gyro > 80 °/s
    SUSPECT --> NORMAL    : timeout 2.5 s or\nrhythmic walk detected

    IMPACT --> CHECKING   : angleChange > 30°
    IMPACT --> NORMAL     : no tilt within 700 ms

    CHECKING --> FALLEN   : still (variance < thr)\nAND multi-axis jerk\nAND uncontrolled motion
    CHECKING --> NORMAL   : upright restored\nor body moved

    FALLEN --> COOLDOWN   : auto re-arm\nafter 10 s
    COOLDOWN --> NORMAL   : detectors reset
```

| Parameter | Value |
|---|---|
| Free-fall trigger | magnitude < 1.0 g for > 80 ms |
| Impact trigger | magnitude > 1.6 g AND gyro > 80 °/s |
| Angle change threshold | > 30° from calibrated baseline |
| Lying angle | > 45° |
| Stillness confirmation | variance < 0.15 (dynamic, calibrated at startup) |
| Walking rejection | ≥ 4 rhythmic peaks within 2.5 s |
| Single-axis dominance reject | one axis > 72% of total jerk (arm swing) |
| Auto re-arm delay | 10 seconds after confirmed fall |

---

## Pin Connections

```
ESP32 Pin      Direction   Connected To
─────────────────────────────────────────────────────────────────────
GPIO 21 (SDA)  ←→          I²C Data  → MAX30102, MLX90614, MPU-6050, LCD
GPIO 22 (SCL)  →           I²C Clock → MAX30102, MLX90614, MPU-6050, LCD
GPIO 14        ←           DHT11 Data output
GPIO 34 (ADC)  ←           MQ-135 Analog output
3.3V           →           VCC for all sensors
GND            —           Common ground
```

> **I²C Note:** Bus defaults to **100 kHz** (required by MLX90614). The firmware switches to **400 kHz** just before MAX30102 reads, then restores 100 kHz. LCD I²C address: `0x27` — change to `0x3F` if not detected. MPU-6050 address: `0x68`.

---

## Project Structure

```
health_monitoring_system/
│
├── ESP Code/
│   └── health_monitoring.ino        # Complete ESP32 firmware
│       ├── [Fall Detection]          #   MPU-6050 6-state machine
│       ├── [Pulse Oximetry]          #   MAX30102 HR + SpO₂
│       ├── [IR Temperature]          #   MLX90614 body temp
│       ├── [Environment]             #   DHT11 + MQ-135
│       ├── [LCD]                     #   16×2 I²C display logic
│       └── [Wi-Fi + HTTP POST]       #   JSON payload to Laravel
│
├── app/
│   ├── Http/Controllers/
│   │   ├── DashboardController.php   # Dashboard view + 24h alert counts
│   │   └── Api/
│   │       ├── SensorController.php  # POST /api/sensor-data
│   │       └── MedicineController.php# CRUD + toggle + dose log
│   └── Models/
│       ├── SensorReading.php         # Vitals model + status accessors
│       ├── Medicine.php              # Medicine schedule model
│       └── MedicineLog.php           # Dose announcement log model
│
├── database/migrations/
│   ├── ..._create_sensor_readings_table.php
│   └── ..._create_medicines_table.php
│
├── resources/views/
│   ├── dashboard.blade.php           # Live dashboard (vitals, charts, alerts)
│   ├── medicines.blade.php           # Medicine CRUD + announcement logs
│   └── layouts/app.blade.php         # Shared layout
│
├── routes/
│   ├── web.php                       # /dashboard, /medicines
│   └── api.php                       # /api/sensor-data, /api/medicines
│
├── .env.example                      # Environment template
├── composer.json                     # PHP dependencies (Laravel 12)
├── package.json                      # JS dependencies (Vite)
└── README.md                         # This file
```

---

## Installation & Setup

### Prerequisites

| Requirement | Version |
|---|---|
| PHP | ≥ 8.2 |
| Composer | Latest |
| Node.js + npm | ≥ 18 |
| Arduino IDE | ≥ 2.x with ESP32 board support |
| Git | Any |

---

### 1 · Clone the Repository

```bash
git clone https://github.com/<your-username>/health_monitoring_system.git
cd health_monitoring_system
```

---

### 2 · Laravel Backend

```bash
# Install PHP dependencies
composer install

# Create environment file and generate app key
cp .env.example .env
php artisan key:generate

# Run database migrations
php artisan migrate

# Build frontend assets
npm install && npm run build

# Start the development server
php artisan serve
```

---

### 3 · ESP32 Firmware

#### A) Install Arduino Libraries

Open **Arduino IDE → Tools → Manage Libraries** and install:

| Library | Author |
|---|---|
| SparkFun MAX3010x Pulse and Proximity Sensor Library | SparkFun Electronics |
| Adafruit MLX90614 Library | Adafruit |
| DHT sensor library | Adafruit |
| ArduinoJson | Benoit Blanchon |
| LiquidCrystal I2C | Frank de Brabander |

#### B) Configure Credentials

Open `ESP Code/health_monitoring.ino` and update these three lines:

```cpp
const char* ssid      = "YOUR_WIFI_SSID";
const char* password  = "YOUR_WIFI_PASSWORD";
const char* serverUrl = "http://YOUR_SERVER_IP:8000/api/sensor-data";
```

Replace `YOUR_SERVER_IP` with the IP address of the machine running `php artisan serve`.

#### C) Upload

| Setting | Value |
|---|---|
| Board | ESP32 Dev Module |
| Port | Your COM port |
| Upload Speed | 921600 |

Click **Upload**. On first boot the LCD shows:

```
Fall Detector v6
Strict+Rearm
```

Keep the device **completely still** for ~2 seconds during calibration:

```
Calibrating...
Keep wrist still
```

After calibration it displays:

```
Calib done!
Thr=0.xxx
```

The device is now actively monitoring.

---

## API Reference

### `POST /api/sensor-data`

Stores a new sensor reading from the ESP32.

**Request**

```http
POST /api/sensor-data
Content-Type: application/json
Accept: application/json
```

```json
{
  "heart_rate":    75,
  "spo2":          98,
  "body_temp":     36.8,
  "room_temp":     27.5,
  "humidity":      65.0,
  "gas_level":     450,
  "gas_alert":     false,
  "fall_detected": false,
  "fan_active":    false,
  "window_open":   false
}
```

**Response `201 Created`**

```json
{
  "message": "Sensor data saved successfully.",
  "id": 123
}
```

---

### Medicine Endpoints

| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/medicines` | List all medicines ordered by time |
| `POST` | `/api/medicines` | Add a new medicine reminder |
| `PUT` | `/api/medicines/{id}` | Update or toggle active state |
| `DELETE` | `/api/medicines/{id}` | Remove a medicine reminder |
| `POST` | `/api/medicines/{id}/log` | Log a dose announcement |

**Add Medicine Body:**

```json
{
  "name":          "Paracetamol",
  "dosage":        "500mg",
  "reminder_time": "08:00",
  "audio_track":   1,
  "is_active":     true,
  "notes":         "Take with food"
}
```

---

## Dashboard


| Panel | What it shows |
|---|---|
| **Alert Banners** | Pulsing red banners for active gas alert or fall event |
| **Vital Sign Cards** | Heart Rate, SpO₂, Body Temp, Room Temp, Humidity, Gas — each with color-coded status badge |
| **History Charts** | HR & SpO₂ trend (last 50 readings); Temperature & Humidity trend (last 50 readings) |
| **System Status** | Fan ON/OFF, Window OPEN/CLOSED, Gas Alert, Fall Detection badges |
| **24h Alert Counts** | Rolling 24-hour count of gas alerts and fall events |
| **Medicine Reminders** | Active schedules with time and audio track number |
| **Recent Announcements** | Last 10 dose logs with relative timestamps |


---

## Group Members

| # | Name | Roll Number |
|---|---|---|
| 1 | Md. Mehedi Hasan Shuvo | 2207028 |
| 2 | Rupam Bose | 2207038|


---
