(() => {
  const shell = document.querySelector('.chat');
  const log = document.getElementById('chatLog');
  const chips = document.getElementById('chips');
  const quick = document.getElementById('quickReplies');
  const form = document.getElementById('composer');
  const input = document.getElementById('msgInput');
  const sendBtn = document.getElementById('sendBtn');
  const endBtn = document.getElementById('endBtn');
  const csrf = shell.dataset.csrf;
  const FINAL = JSON.parse(shell.dataset.final);   // final survey texts from the server
  let busy = false;
  let phase = 'chat';

  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  const api = params => fetch('api/chat.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: new URLSearchParams(params) })
    .then(async res => { const data = await res.json(); if (!res.ok) throw new Error(data.error || 'Request failed'); return data; });

  // Plain text -> safe HTML. Lines starting with "- " become a bullet list.
  function render(text) {
    const out = []; let list = [];
    const flush = () => { if (list.length) { out.push('<ul>' + list.map(l => `<li>${l}</li>`).join('') + '</ul>'); list = []; } };
    for (const line of text.split('\n')) {
      const t = line.trim();
      if (!t) continue;
      if (/^[-●•]\s*/.test(t)) list.push(esc(t.replace(/^[-●•]\s*/, '')));
      else { flush(); out.push(`<p>${esc(t)}</p>`); }
    }
    flush();
    return out.join('');
  }

  function fill(el) {
    const bot = !el.classList.contains('user');
    el.innerHTML = (bot ? '<img class="avatar" src="assets/logo.svg" alt="">' : '') +
      `<div class="bubble">${render(el.dataset.body)}</div>`;
  }

  function add(sender, text, extra = '') {
    const el = document.createElement('div');
    el.className = `msg ${sender} ${extra} enter`.trim();
    el.dataset.body = text;
    fill(el);
    log.appendChild(el);
    scroll();
  }

  function scroll() { log.scrollTo({ top: log.scrollHeight, behavior: 'smooth' }); }

  function typing() {
    const el = document.createElement('div');
    el.className = 'msg bot enter';
    el.innerHTML = '<img class="avatar" src="assets/logo.svg" alt=""><div class="bubble typing"><i></i><i></i><i></i></div>';
    log.appendChild(el); scroll();
    return el;
  }

  // ---- Final survey card (shown once, after "End chat") ----
  function showSurvey() {
    if (log.querySelector('.survey-card')) return;
    const el = document.createElement('div');
    el.className = 'msg bot enter survey-msg';
    const rows = Object.entries(FINAL.questions).map(([key, q]) => `
      <div class="rate-row">
        <span class="rate-q">${esc(q)}</span>
        <div class="scale" role="radiogroup" aria-label="${esc(q)}">
          ${[0, 1, 2, 3, 4, 5].map(v => `<button type="button" role="radio" aria-checked="false" data-key="${key}" data-v="${v}">${v}</button>`).join('')}
        </div>
      </div>`).join('');
    el.innerHTML = `<img class="avatar" src="assets/logo.svg" alt="">
      <form class="survey-card">
        ${rows}
        <div class="rate-foot"><span>${esc(FINAL.note)}</span>
          <button type="submit" class="survey-send" disabled>Send</button></div>
        <p class="survey-err" hidden></p>
      </form>`;
    log.appendChild(el);
    scroll();

    const card = el.querySelector('.survey-card');
    const answers = {};
    card.querySelectorAll('.scale button').forEach(b => b.addEventListener('click', () => {
      answers[b.dataset.key] = b.dataset.v;
      b.parentElement.querySelectorAll('button').forEach(x => {
        x.classList.toggle('on', x === b);
        x.setAttribute('aria-checked', x === b ? 'true' : 'false');
      });
      card.querySelector('.survey-send').disabled = Object.keys(answers).length < Object.keys(FINAL.questions).length;
    }));
    card.addEventListener('submit', async e => {
      e.preventDefault();
      const send = card.querySelector('.survey-send');
      send.disabled = true;
      try {
        const data = await api({ action: 'final_rate', ...answers });
        card.classList.add('saved');
        card.querySelectorAll('button').forEach(b => { b.disabled = true; });
        const t = typing(); await sleep(700); t.remove();
        add('bot', data.thanks);
        update(data);
      } catch (err) {
        const p = card.querySelector('.survey-err');
        p.textContent = err.message; p.hidden = false; send.disabled = false;
      }
    });
  }

  function update(state) {
    phase = state.phase;
    endBtn.hidden = phase !== 'chat';
    endBtn.disabled = !state.can_end;   // enabled once the conversation has started

    // Screening question pending: show answer buttons instead of suggestions.
    quick.innerHTML = '';
    quick.hidden = !state.pending;
    (state.pending || []).forEach(o => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'quick'; b.textContent = o.label;
      b.onclick = () => post({ action: 'screen', value: o.value }, o.label);
      quick.appendChild(b);
    });

    chips.innerHTML = '';
    chips.hidden = !!state.pending || !state.suggestions.length;
    state.suggestions.forEach(q => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'chip'; b.textContent = q;
      b.onclick = () => post({ message: q }, q);
      chips.appendChild(b);
    });

    // After "End chat" the composer is closed; the survey (or the closing note) takes its place.
    form.hidden = phase !== 'chat';
    shell.classList.toggle('ended', phase !== 'chat');
    if (phase === 'survey') showSurvey();
    if (phase === 'closed' && !log.querySelector('.survey-card') && !log.querySelector('.closed-note')) {
      const n = document.createElement('p');
      n.className = 'closed-note'; n.textContent = 'This conversation has ended. You can start a new chat at any time.';
      log.appendChild(n);
    }
  }

  async function post(params, shownText) {
    if (busy || phase !== 'chat') return;
    busy = true;
    quick.hidden = true;
    if (shownText) add('user', shownText);
    let t = typing();
    const started = Date.now();
    try {
      const data = await api(params);
      for (let i = 0; i < data.replies.length; i++) {
        const r = data.replies[i];
        // Short natural pause so replies don't appear instantly.
        const wait = Math.min(1500, 450 + r.body.length * 3) - (i === 0 ? Date.now() - started : 0);
        if (wait > 0) await sleep(wait);
        t.remove();
        add('bot', r.body, r.crisis ? 'crisis' : '');
        if (i < data.replies.length - 1) t = typing();
      }
      update(data);
    } catch (err) {
      t.remove();
      add('bot', 'Sorry, something went wrong. Please try again.');
    } finally {
      busy = false;
      if (phase === 'chat') input.focus();
    }
  }

  function sendTyped() {
    const text = input.value.trim();
    if (!text || busy) return;
    input.value = ''; autosize();
    post({ message: text }, text);
  }

  function autosize() {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 160) + 'px';
    sendBtn.disabled = !input.value.trim();
  }

  form.addEventListener('submit', e => { e.preventDefault(); sendTyped(); });
  input.addEventListener('input', autosize);
  input.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendTyped(); }
  });
  endBtn.addEventListener('click', () => post({ action: 'end' }, null));

  log.querySelectorAll('.msg').forEach(fill);
  log.scrollTop = log.scrollHeight;
  fetch('api/chat.php').then(r => r.json()).then(update);
})();
