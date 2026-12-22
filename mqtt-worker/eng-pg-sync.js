// =====================================================================
// PT ONEJECT BMS — READ-ONLY ENGINEERING POSTGRESQL SYNC WORKER
// Pulls real-time & 24h historical Temp/RH from Engineering MONITORING_BB1
// (10 production datalog_* tables) into local BMS PostgreSQL (bms_oji).
// All credentials are loaded strictly from ../.env (gitignored).
// =====================================================================
const fs = require('fs');
const path = require('path');
const { Pool } = require('pg');

// Load .env from Laravel root without hardcoding any credentials
const envPath = path.resolve(__dirname, '..', '.env');
if (fs.existsSync(envPath)) {
  for (const line of fs.readFileSync(envPath, 'utf8').split(/\r?\n/)) {
    const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/);
    if (m && !(m[1] in process.env)) {
      process.env[m[1]] = m[2].replace(/^['"]|['"]$/g, '');
    }
  }
}

for (const k of ['DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'ENG_DB_HOST', 'ENG_DB_DATABASE', 'ENG_DB_USERNAME', 'ENG_DB_PASSWORD']) {
  if (!process.env[k]) {
    console.error(`[eng-pg-sync] FATAL: Missing required env var ${k} in .env`);
    process.exit(1);
  }
}

// 1:1 Mapping from Engineering MONITORING_BB1 tables -> BMS bms_rooms.id
// Uses datalog_* for 24h backfill and automatically prefers live_* (e.g. live_dialyzer) when present.
// Displays PV values (suhu_pv, humidity_pv) and syncs SV / tolerance (e.g. eo3_offside / 10) from server DB.
const TABLE_MAP = [
  { table: 'datalog_injection_p1', liveTable: 'live_injection_p1', roomId: 'Injection_Phase_1' },
  { table: 'datalog_injection_p2', liveTable: 'live_injection_p2', roomId: 'Injection_Phase_2' },
  { table: 'datalog_needle_p1',    liveTable: 'live_needle_p1',    roomId: 'Assembly_Needle' },
  { table: 'datalog_assy_wego',    liveTable: 'live_assy_wego',    roomId: 'BCT_Phase_2' },
  { table: 'datalog_syringe_p1',   liveTable: 'live_syringe_p1',   roomId: 'Assembly_Syringe_Phase_1' },
  { table: 'datalog_syringe_p2',   liveTable: 'live_syringe_p2',   roomId: 'Assembly_Syringe_Phase_2' },
  { table: 'datalog_ivd',          liveTable: 'live_ivd',          roomId: 'IV_Catheter' },
  { table: 'datalog_dialyzer',     liveTable: 'live_dialyzer',     roomId: 'Dialyzer', hasOffside: true, liveTsCol: 'timestamp' },
  { table: 'datalog_bb1',          liveTable: 'live_bb1',          roomId: 'Blood_Bag' },
  { table: 'datalog_bb2',          liveTable: 'live_bb2',          roomId: 'Blood_Bag_2' },
  { table: 'datalog_bb3',          liveTable: 'live_bb3',          roomId: 'Blood_Bag_3' },
];

const SYNC_MS = Math.max(3000, Number(process.env.ENG_SYNC_INTERVAL_MS || 5000));

const bmsPool = new Pool({
  host: process.env.DB_HOST || '127.0.0.1',
  port: Number(process.env.DB_PORT || 5432),
  database: process.env.DB_DATABASE,
  user: process.env.DB_USERNAME,
  password: process.env.DB_PASSWORD,
});
bmsPool.on('error', (err) => console.error('[eng-pg-sync] local PG pool idle error:', err.message));

const engPool = new Pool({
  host: process.env.ENG_DB_HOST,
  port: Number(process.env.ENG_DB_PORT || 5432),
  database: process.env.ENG_DB_DATABASE,
  user: process.env.ENG_DB_USERNAME,
  password: process.env.ENG_DB_PASSWORD,
  connectionTimeoutMillis: 8000,
  idleTimeoutMillis: 30000,
  max: 3,
});
engPool.on('error', (err) => console.error('[eng-pg-sync] Eng PG pool idle error (will auto-reconnect):', err.message));

const lastSeenId = new Map();
const lastLiveTs = new Map();
let availableLiveTables = new Set();

async function refreshLiveTableList() {
  try {
    const res = await engPool.query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename LIKE 'live_%'");
    availableLiveTables = new Set(res.rows.map((r) => r.tablename));
    if (availableLiveTables.size > 0) {
      console.log('[eng-pg-sync] Active live_* tables detected:', [...availableLiveTables].join(', '));
    }
  } catch (e) {
    console.error('[eng-pg-sync] Failed to check live_* tables:', e.message);
  }
}

function validTemp(v) {
  return typeof v === 'number' && Number.isFinite(v) && v > -20 && v < 80;
}

function validRh(v) {
  return typeof v === 'number' && Number.isFinite(v) && v >= 0 && v <= 100;
}

async function backfill7d() {
  // Verify Engineering DB connectivity FIRST before touching any local readings!
  try {
    await engPool.query('SELECT 1');
  } catch (e) {
    console.warn(`[eng-pg-sync] Skipping backfill — Engineering DB unreachable (${e.message}). Local bms_oji data preserved.`);
    return;
  }
  const prodIds = TABLE_MAP.map((x) => x.roomId);
  console.log(`[eng-pg-sync] Refreshing 7-day real history for ${prodIds.length} production rooms...`);
  await bmsPool.query('DELETE FROM bms_readings WHERE room_id = ANY($1::text[])', [prodIds]);

  let totalInserted = 0;
  for (const { table, roomId } of TABLE_MAP) {
    try {
      // Pull up to 7 days of real history (downsampled cleanly to ~600 points + exact latest row)
      const res = await engPool.query(`
        SELECT id, "timestamp" AS ts, suhu_pv, humidity_pv
        FROM "${table}"
        WHERE "timestamp" >= NOW() - INTERVAL '7 days'
        ORDER BY id ASC
      `);
      let rows = res.rows;
      if (rows.length === 0) {
        const fb = await engPool.query(`SELECT id, "timestamp" AS ts, suhu_pv, humidity_pv FROM "${table}" ORDER BY id DESC LIMIT 20`);
        rows = fb.rows.reverse();
      }
      const step = Math.max(1, Math.floor(rows.length / 600));
      const picked = rows.filter((_, idx) => idx % step === 0 || idx === rows.length - 1);

      for (const r of picked) {
        const temp = Number(r.suhu_pv);
        const rh = Number(r.humidity_pv);
        if (!validTemp(temp)) continue;
        const tsMs = new Date(r.ts).getTime();
        if (!Number.isFinite(tsMs)) continue;
        await bmsPool.query(
          'INSERT INTO bms_readings (ts, room_id, temp, rh, battery, lq) VALUES ($1, $2, $3, $4, 100, 255)',
          [tsMs, roomId, Number(temp.toFixed(1)), validRh(rh) ? Number(rh.toFixed(1)) : null]
        );
        totalInserted++;
      }
      if (rows.length > 0) {
        const latest = rows[rows.length - 1];
        lastSeenId.set(table, BigInt(latest.id));
        console.log(`[eng-pg-sync] Backfilled 7d ${table} -> ${roomId}: ${picked.length} pts (latest ${latest.suhu_pv}°C / ${latest.humidity_pv}%RH)`);
      }
    } catch (e) {
      console.error(`[eng-pg-sync] Backfill error on ${table}:`, e.message);
    }
  }
  console.log(`[eng-pg-sync] 7-day backfill complete: ${totalInserted} real factory readings loaded.`);
}

async function syncRoomSpecFromRow(roomId, row, hasOffside) {
  const numOrNull = (v) => (v !== undefined && v !== null && v !== '' && Number.isFinite(Number(v)) ? Number(v) : null);
  const sv = numOrNull(row.suhu_sv);
  const rhSv = numOrNull(row.humidity_sv);
  const inv = numOrNull(row.inverter);
  const scr = numOrNull(row.scr);
  const mot = numOrNull(row.motorized);

  // Always store real PLC AHU telemetry (inverter Hz, SCR %, motorized valve %, SV)
  await bmsPool.query(
    `UPDATE bms_rooms
     SET ahu_inverter  = COALESCE($1, ahu_inverter),
         ahu_scr       = COALESCE($2, ahu_scr),
         ahu_motorized = COALESCE($3, ahu_motorized),
         ahu_suhu_sv   = COALESCE($4, ahu_suhu_sv),
         ahu_rh_sv     = COALESCE($5, ahu_rh_sv)
     WHERE id = $6`,
    [inv, scr, mot, sv, rhSv, roomId]
  );

  // Only sync temp_sp for valid cleanroom range (18..26°C) so non-standard PLC SV (e.g. BB2=33) never triggers false alarms
  const hasValidCleanroomSv = sv !== null && sv >= 18 && sv <= 26;
  if (hasOffside && row.eo3_offside !== undefined && row.eo3_offside !== null) {
    const tol = Number((Number(row.eo3_offside) / 10).toFixed(2));
    if (hasValidCleanroomSv && Number.isFinite(tol) && tol > 0) {
      await bmsPool.query('UPDATE bms_rooms SET temp_sp = $1, temp_tol = $2 WHERE id = $3', [sv, tol, roomId]);
    }
  } else if (hasValidCleanroomSv && roomId !== 'Blood_Bag_2') {
    await bmsPool.query('UPDATE bms_rooms SET temp_sp = $1 WHERE id = $2', [sv, roomId]);
  }
}

async function pollOnce() {
  let newCount = 0;
  for (const { table, liveTable, roomId, hasOffside, liveTsCol } of TABLE_MAP) {
    try {
      const liveExtraCols = hasOffside
        ? ', suhu_sv, humidity_sv, inverter, scr, motorized, eo3_offside'
        : ', suhu_sv, humidity_sv, inverter, scr, motorized';
      const extraCols = hasOffside ? ', suhu_sv, eo3_offside' : ', suhu_sv';
      if (liveTable && availableLiveTables.has(liveTable)) {
        try {
          // All live_* tables use "timestamp" + suhu_pv, humidity_pv, suhu_sv, humidity_sv, inverter, scr, motorized
          const res = await engPool.query(
            `SELECT EXTRACT(EPOCH FROM "timestamp") * 1000 AS ts_ms, suhu_pv, humidity_pv${liveExtraCols} FROM "${liveTable}" ORDER BY "timestamp" DESC LIMIT 1`
          );
          if (res.rows.length > 0) {
            const r = res.rows[0];
            const tsMs = Math.round(Number(r.ts_ms));
            const prevTs = lastLiveTs.get(liveTable) || 0;
            const temp = Number(r.suhu_pv);
            const rh = Number(r.humidity_pv);
            await syncRoomSpecFromRow(roomId, r, hasOffside);
            if (Number.isFinite(tsMs) && tsMs > prevTs && validTemp(temp)) {
              await bmsPool.query(
                'INSERT INTO bms_readings (ts, room_id, temp, rh, battery, lq) VALUES ($1, $2, $3, $4, 100, 255)',
                [tsMs, roomId, Number(temp.toFixed(1)), validRh(rh) ? Number(rh.toFixed(1)) : null]
              );
              lastLiveTs.set(liveTable, tsMs);
              newCount++;
            }
          }
          continue;
        } catch (liveErr) {
          // If Engineering hasn't granted SELECT on a brand-new live_* table yet, seamlessly fall back to datalog_*
          availableLiveTables.delete(liveTable);
          console.warn(`[eng-pg-sync] ${liveTable} fallback to ${table} (${liveErr.message})`);
        }
      }

      const prevId = lastSeenId.get(table) || 0n;
      const res = await engPool.query(
        `SELECT id, "timestamp" AS ts, suhu_pv, humidity_pv${extraCols} FROM "${table}" WHERE id > $1 ORDER BY id ASC LIMIT 50`,
        [prevId.toString()]
      );
      for (const r of res.rows) {
        const temp = Number(r.suhu_pv);
        const rh = Number(r.humidity_pv);
        const tsMs = new Date(r.ts).getTime();
        if (validTemp(temp) && Number.isFinite(tsMs)) {
          await bmsPool.query(
            'INSERT INTO bms_readings (ts, room_id, temp, rh, battery, lq) VALUES ($1, $2, $3, $4, 100, 255)',
            [tsMs, roomId, Number(temp.toFixed(1)), validRh(rh) ? Number(rh.toFixed(1)) : null]
          );
          newCount++;
        }
        lastSeenId.set(table, BigInt(r.id));
      }
      if (res.rows.length > 0) {
        await syncRoomSpecFromRow(roomId, res.rows[res.rows.length - 1], hasOffside);
      }
    } catch (e) {
      console.error(`[eng-pg-sync] Poll error (${liveTable || table}):`, e.message);
    }
  }
  if (newCount > 0) {
    console.log(`[eng-pg-sync] Synced ${newCount} new live PV reading(s) @ ${new Date().toLocaleTimeString('id-ID')}`);
  }
}

(async () => {
  console.log(`[eng-pg-sync] Connecting READ-ONLY to ${process.env.ENG_DB_HOST}/${process.env.ENG_DB_DATABASE} -> local ${process.env.DB_DATABASE}...`);
  await refreshLiveTableList();
  await backfill7d();
  await pollOnce();
  console.log(`[eng-pg-sync] Live PV polling started (every ${SYNC_MS / 1000}s)...`);
  setInterval(() => { pollOnce().catch((e) => console.error('[eng-pg-sync]', e.message)); }, SYNC_MS);
  // Auto-detect any new live_* tables added by Engineering every 60s
  setInterval(() => { refreshLiveTableList().catch(() => {}); }, 60000);
})().catch((e) => {
  console.error('[eng-pg-sync] FATAL:', e.message);
  process.exit(1);
});
