// =====================================================================
// PT ONEJECT BMS — MQTT TO POSTGRESQL (bms_oji) BRIDGE WORKER
// Subscribes to Zigbee2MQTT (SONOFF SNZB-02P via ZBDongle-P) on mqtt://localhost:1883
// and inserts live sensor readings directly into PostgreSQL `bms_oji.bms_readings`.
// =====================================================================
const fs = require('fs');
const path = require('path');
const mqtt = require('mqtt');
const { Pool } = require('pg');

// Load credentials from parent Laravel .env (gitignored) without hardcoding secrets
const envPath = path.resolve(__dirname, '..', '.env');
if (fs.existsSync(envPath)) {
  for (const line of fs.readFileSync(envPath, 'utf8').split(/\r?\n/)) {
    const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/);
    if (m && !(m[1] in process.env)) {
      process.env[m[1]] = m[2].replace(/^['"]|['"]$/g, '');
    }
  }
}

const MQTT_URL = process.env.MQTT_URL || 'mqtt://localhost:1883';
const pool = new Pool({
  host: process.env.DB_HOST || '127.0.0.1',
  port: Number(process.env.DB_PORT || 5432),
  database: process.env.DB_DATABASE || 'bms_oji',
  user: process.env.DB_USERNAME || 'postgres',
  password: process.env.DB_PASSWORD || '',
});

const client = mqtt.connect(MQTT_URL, { clientId: 'oneject-pg-worker' });

client.on('connect', () => {
  console.log(`[mqtt-pg-worker] Connected to ${MQTT_URL} -> PostgreSQL (${pool.options.database})`);
  client.subscribe('zigbee2mqtt/+');
});

client.on('message', async (topic, buf) => {
  const roomId = topic.split('/')[1];
  if (!roomId || roomId === 'bridge' || roomId === 'Water_Meter') return;
  try {
    const p = JSON.parse(buf.toString());
    if (typeof p.temperature !== 'number') return;
    const ts = Date.now();
    await pool.query(
      'INSERT INTO bms_readings (ts, room_id, temp, rh, battery, lq) VALUES ($1, $2, $3, $4, $5, $6)',
      [ts, roomId, p.temperature, p.humidity ?? null, p.battery ?? null, p.linkquality ?? null]
    );
  } catch (err) {
    if (err.code !== '23503') console.error('[mqtt-pg-worker] insert error:', err.message);
  }
});
