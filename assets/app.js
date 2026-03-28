// =====================================================
// Frontend App — Sistema Multicanal
// assets/app.js
//
// Patrones: Observer (AppEvents), Module Pattern
// Fetch API con manejo de errores y estado de UI
// SEGURIDAD: escapeHtml previene XSS al insertar en DOM
// =====================================================

'use strict';

// ── Patrón Observer en JavaScript ───────────────────
class AppEvents {
  #listeners = {};
  on(ev, fn)  { (this.#listeners[ev] ??= []).push(fn); }
  emit(ev, d) { (this.#listeners[ev] ?? []).forEach(fn => fn(d)); }
}
const events = new AppEvents();

// ── Prevenir XSS al insertar texto en el DOM ────────
const esc = t => String(t)
  .replace(/&/g,'&amp;')
  .replace(/</g,'&lt;')
  .replace(/>/g,'&gt;')
  .replace(/"/g,'&quot;');

// ── Cargar estado de Circuit Breakers ───────────────
async function loadCircuitStatus() {
  try {
    const res  = await fetch('api/status.php');
    const data = await res.json();
    const map  = {
      CLOSED:    '🟢 Operativo',
      OPEN:      '🔴 Cortado',
      HALF_OPEN: '🟡 Recuperando',
    };
    document.getElementById('cbPanel').innerHTML = data.map(cb => {
      const cls = cb.estado.toLowerCase().replace('_','-');  // half_open → half-open → cb-half_open
      return `<div class="cb-badge cb-${esc(cb.estado.toLowerCase())}">
                <span class="dot"></span>
                ${esc(cb.canal)}: ${map[cb.estado] || cb.estado}
              </div>`;
    }).join('');
  } catch (e) {
    console.error('No se pudo cargar estado CB:', e);
  }
}

// ── Cargar historial desde BD ────────────────────────
async function loadHistory() {
  try {
    const res  = await fetch('api/history.php');
    const rows = await res.json();
    const tbody = document.getElementById('historialBody');

    if (!rows.length) {
      tbody.innerHTML = '<tr><td colspan="6" style="color:var(--muted);text-align:center;padding:24px;font-size:.75rem;">Sin registros aún</td></tr>';
      return;
    }

    const icons = { email:'📧', sms:'💬', push:'🔔' };
    tbody.innerHTML = rows.map(r => `
      <tr>
        <td style="color:var(--muted)">${esc(r.created_at)}</td>
        <td>${esc(r.nombre)}</td>
        <td class="canal-${esc(r.canal)}">${icons[r.canal] || ''} ${esc(r.canal.toUpperCase())}</td>
        <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"
            title="${esc(r.asunto)}">${esc(r.asunto)}</td>
        <td style="color:var(--muted);text-align:center">${esc(r.intentos)}</td>
        <td><span class="badge badge-${esc(r.estado)}">${esc(r.estado)}</span></td>
      </tr>`
    ).join('');
  } catch (e) {
    console.error('Error cargando historial:', e);
  }
}

// ── Actualizar estadísticas visuales ────────────────
function updateStats(stats) {
  document.getElementById('stat-total').textContent    = stats.total;
  document.getElementById('stat-ok').textContent       = stats.ok;
  document.getElementById('stat-fallback').textContent = stats.fallback;
  document.getElementById('stat-fail').textContent     = stats.fail;
}

// ── Obtener canales seleccionados ────────────────────
function getSelectedChannels() {
  return [...document.querySelectorAll('input[name="canal"]:checked')].map(el => el.value);
}

// ── Renderizar orden de prioridad ────────────────────
function renderPriority() {
  const canales = getSelectedChannels();
  const icons   = { email:'📧', sms:'💬', push:'🔔' };
  const list    = document.getElementById('priorityList');

  if (!canales.length) {
    list.innerHTML = '<span style="color:var(--muted);font-size:.75rem">Ningún canal seleccionado</span>';
    return;
  }

  list.innerHTML = canales.map((c, i) =>
    `<div class="pitem"><span class="num">${i + 1}</span>${icons[c]} ${c}</div>`
    + (i < canales.length - 1 ? '<span style="color:var(--muted);font-size:.7rem">→</span>' : '')
  ).join('');
}

// ── Toggle visual de canales ─────────────────────────
function setupChannelToggles() {
  document.querySelectorAll('.ch').forEach(tog => {
    const inp = tog.querySelector('input');
    const val = inp.value;

    // Estado inicial
    if (inp.checked) tog.classList.add(`on-${val}`);

    inp.addEventListener('change', () => {
      tog.classList.toggle(`on-${val}`, inp.checked);
      renderPriority();
    });
  });
}

// ── Log visual ───────────────────────────────────────
function log(type, msg) {
  const area = document.getElementById('logArea');
  const now  = new Date().toLocaleTimeString('es', { hour12: false });

  if (area.querySelector('.log-empty')) area.innerHTML = '';

  const line = document.createElement('div');
  line.className = 'log-line';
  line.innerHTML = `<span class="log-t">${now}</span><span class="log-${type}">${esc(msg)}</span>`;
  area.appendChild(line);
  area.scrollTop = area.scrollHeight;
}

// ── Mostrar resultado ────────────────────────────────
function showResult(type, title, detail) {
  const panel = document.getElementById('resultado');
  panel.style.display = 'block';
  panel.className     = `result result-${type}`;
  panel.innerHTML     = `<div class="result-title">${title}</div><div class="result-detail">${detail}</div>`;
}

// ── Enviar notificación ──────────────────────────────
document.getElementById('btnSend').addEventListener('click', async () => {
  const btn     = document.getElementById('btnSend');
  const canales = getSelectedChannels();

  const asunto  = document.getElementById('asunto').value.trim();
  const mensaje = document.getElementById('mensaje').value.trim();
  const uid     = document.getElementById('usuario').value;

  // Validación básica en frontend
  if (!asunto || !mensaje) {
    showResult('error', '⚠ Campos requeridos', 'Completa el asunto y el mensaje antes de enviar.');
    return;
  }
  if (!canales.length) {
    showResult('error', '⚠ Sin canales', 'Selecciona al menos un canal de envío.');
    return;
  }

  // Estado de carga
  btn.classList.add('loading');
  btn.disabled = true;
  document.getElementById('resultado').style.display = 'none';

  log('info', `Iniciando envío → canales: ${canales.join(' → ')}`);

  const payload = {
    usuario_id: parseInt(uid),
    asunto,
    mensaje,
    canales,
  };

  try {
    const res  = await fetch('api/send.php', {
      method:  'POST',
      headers: { 'Content-Type': 'application/json' },
      body:    JSON.stringify(payload),
    });
    const data = await res.json();

    // Emitir resultado al Observer
    events.emit('send_result', { ok: data.ok, data });

  } catch (e) {
    events.emit('send_result', { ok: false, data: { error: e.message } });
  } finally {
    btn.classList.remove('loading');
    btn.disabled = false;
  }
});

// ── Observer: reaccionar al resultado ────────────────
events.on('send_result', ({ ok, data }) => {
  if (ok) {
    const tipo = data.fallback ? 'fallback' : 'ok';
    const titulo = data.fallback
      ? '⚡ Enviado con Fallback automático'
      : '✓ Enviado correctamente';
    const detalle = data.fallback
      ? `Canal principal falló. Usado: <strong>${esc(data.canal_usado.toUpperCase())}</strong> como alternativa.`
      : `Canal: <strong>${esc(data.canal_usado.toUpperCase())}</strong>`;

    showResult(tipo, titulo, detalle);
    log('success', `✓ Enviado via ${data.canal_usado.toUpperCase()}${data.fallback ? ' [FALLBACK]' : ''}`);
  } else {
    const errores = data.intentos
      ? Object.entries(data.intentos).map(([k,v]) => `${k}: ${v}`).join(' | ')
      : (data.error || 'Error desconocido');
    showResult('error', '✕ Todos los canales fallaron', esc(errores));
    log('error', `✗ Fallo total: ${errores}`);
  }

  loadHistory();
  loadCircuitStatus();
});

// ── Inicialización ───────────────────────────────────
setupChannelToggles();
renderPriority();
loadCircuitStatus();
loadHistory();

// Actualizar estado Circuit Breakers cada 30 segundos
setInterval(loadCircuitStatus, 30_000);
