(function () {
  const stateEl = document.getElementById('state');
  const logEl = document.getElementById('log');
  const nickEl = document.getElementById('nick');
  const msgEl = document.getElementById('message');
  const btnConnect = document.getElementById('btnConnect');
  const btnDisconnect = document.getElementById('btnDisconnect');
  const btnSend = document.getElementById('btnSend');

  let socket = null;

  function setState(text) {
    stateEl.textContent = text;
  }

  function addLine(html, cls) {
    const div = document.createElement('div');
    div.className = 'msg ' + (cls || '');
    div.innerHTML = html;
    logEl.appendChild(div);
    logEl.scrollTop = logEl.scrollHeight;
  }

  function now() {
    const d = new Date();
    return d.toLocaleTimeString();
  }

  function connect() {
    if (socket && socket.readyState === WebSocket.OPEN) return;

    const url = "ws://localhost:9000";
    try {
      socket = new WebSocket(url);
    } catch (e) {
      addLine("No se pudo abrir el WebSocket: " + e.message, "sys");
      return;
    }

    socket.onopen = function () {
      setState('Conectado');
      btnDisconnect.disabled = false;
      btnSend.disabled = false;
      addLine("Conectado al servidor.", "sys");
    };

    socket.onmessage = function (evt) {
      let payload = null;
      try { payload = JSON.parse(evt.data); } catch (e) {}

      if (payload && payload.type === "chat") {
        const nick = payload.nick || "Anon";
        const text = payload.message || "";
        const t = payload.time || now();
        addLine(`<span class="me">${escapeHtml(nick)}</span>: ${escapeHtml(text)} <span class="time">${t}</span>`);
      } else if (payload && payload.type === "system") {
        const t = payload.time || now();
        addLine(`${escapeHtml(payload.message || "")} <span class="time">${t}</span>`, "sys");
      } else {
        addLine(escapeHtml(evt.data));
      }
    };

    socket.onclose = function () {
      setState('Desconectado');
      btnDisconnect.disabled = true;
      btnSend.disabled = true;
      addLine("Desconectado.", "sys");
    };

    socket.onerror = function (err) {
      addLine("Error de socket.", "sys");
    };
  }

  function disconnect() {
    if (socket) {
      socket.close();
      socket = null;
    }
  }

  function send() {
    if (!socket || socket.readyState !== WebSocket.OPEN) return;
    const nick = (nickEl.value || "").trim();
    const msg = (msgEl.value || "").trim();
    if (!nick) {
      alert("Ingresá tu Nick.");
      return;
    }
    if (!msg) return;

    const payload = { nick: nick, message: msg };
    socket.send(JSON.stringify(payload));
    msgEl.value = "";
    msgEl.focus();
  }

  function escapeHtml(s) {
    return s.replace(/[&<>"']/g, function (c) {
      return ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
      })[c];
    });
  }

  btnConnect.addEventListener('click', connect);
  btnDisconnect.addEventListener('click', disconnect);
  btnSend.addEventListener('click', send);
  msgEl.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      send();
    }
  });
})();