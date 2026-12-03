(function () {
  'use strict';
  var P = window.PONTO;
  var $ = function (id) { return document.getElementById(id); };
  var offset = P.servidorMs - Date.now();   // relógio sincronizado com o servidor
  var pos = null, camOk = false, enviando = false, stream = null;

  // ---------- Relógio ----------
  var dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
  function z(n) { return (n < 10 ? '0' : '') + n; }
  function tick() {
    var d = new Date(Date.now() + offset);
    $('hora').textContent = z(d.getHours()) + ':' + z(d.getMinutes()) + ':' + z(d.getSeconds());
    $('data').textContent = dias[d.getDay()] + ', ' + z(d.getDate()) + '/' + z(d.getMonth() + 1) + '/' + d.getFullYear();
  }
  tick(); setInterval(tick, 1000);

  function atualizarBotao() { $('bater').disabled = !(pos && camOk) || enviando; }
  function mostrarErro(html) { $('resultado').innerHTML = '<div class="alerta erro">' + html + '</div>'; }

  // ---------- Câmera ----------
  // A câmera pode ser desligada pelo celular quando a tela bloqueia ou o site fica
  // em segundo plano. Por isso ela é (re)ligada sempre que necessário.
  function cameraViva() {
    var v = $('video');
    if (!stream || !v.videoWidth || !v.videoHeight) return false;
    return stream.getVideoTracks().some(function (t) { return t.readyState === 'live'; });
  }
  function iniciarCamera() {
    camOk = false; atualizarBotao();
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      $('cam-msg').hidden = false;
      $('cam-msg').textContent = 'Este navegador não permite usar a câmera. Use o Chrome ou o Safari atualizados (o site precisa estar em https).';
      return Promise.resolve(false);
    }
    $('cam-msg').hidden = false; $('cam-msg').textContent = 'Abrindo a câmera…';
    return navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 720 } }, audio: false })
      .then(function (s) {
        stream = s;
        var v = $('video');
        v.srcObject = s;
        return new Promise(function (ok) {
          var pronto = function () { camOk = true; $('cam-msg').hidden = true; atualizarBotao(); ok(true); };
          if (v.readyState >= 1 && v.videoWidth) pronto(); else v.onloadedmetadata = pronto;
          var p = v.play && v.play(); if (p && p.catch) p.catch(function () {});
        });
      })
      .catch(function () {
        $('cam-msg').hidden = false;
        $('cam-msg').textContent = 'Permita o acesso à câmera para registrar o ponto (toque no cadeado ao lado do endereço do site).';
        return false;
      });
  }
  iniciarCamera();

  // ---------- Voltou para o site depois de um tempo ----------
  // Se o site ficou escondido por mais de 2 minutos (celular bloqueado, outro app),
  // recarrega a página: atualiza login, câmera, GPS e o tipo de marcação.
  var escondidoEm = 0;
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { escondidoEm = Date.now(); return; }
    if (escondidoEm && Date.now() - escondidoEm > 2 * 60 * 1000 && !enviando) { location.reload(); return; }
    if (!cameraViva()) iniciarCamera();
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });

  // ---------- GPS ----------
  function distancia(a, b, c, d) {
    var R = 6371000, r = Math.PI / 180;
    var x = Math.sin((c - a) * r / 2), y = Math.sin((d - b) * r / 2);
    var h = x * x + Math.cos(a * r) * Math.cos(c * r) * y * y;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
  }
  function fmtDist(m) { return m >= 1000 ? (m / 1000).toFixed(1).replace('.', ',') + ' km' : Math.round(m) + ' m'; }

  function onPos(p) {
    pos = { lat: p.coords.latitude, lng: p.coords.longitude, precisao: p.coords.accuracy };
    var el = $('gps'), melhor = null, dist = Infinity;
    P.clinicas.forEach(function (c) {
      var d = distancia(pos.lat, pos.lng, c.lat, c.lng);
      if (d < dist) { dist = d; melhor = c; }
    });
    el.classList.remove('carregando', 'ok', 'fora');
    if (!melhor) { el.textContent = 'Nenhuma clínica cadastrada.'; return; }
    var dentro = dist <= melhor.raio + Math.min(pos.precisao, P.folga);
    el.classList.add(dentro ? 'ok' : 'fora');
    el.textContent = dentro
      ? '📍 Você está na ' + melhor.nome + ' (' + fmtDist(dist) + ', GPS ±' + Math.round(pos.precisao) + ' m)'
      : '📍 Você está a ' + fmtDist(dist) + ' da ' + melhor.nome + (P.bloquear ? ' — vá até a clínica para bater o ponto.' : '');
    atualizarBotao();
  }
  function onErro(e) {
    var el = $('gps'); el.classList.remove('carregando'); el.classList.add('fora');
    el.textContent = e.code === 1
      ? 'Permita o acesso à localização para registrar o ponto (e deixe o GPS do celular ligado).'
      : 'Não foi possível obter a localização. Verifique se o GPS está ligado.';
  }
  if (!navigator.geolocation) onErro({ code: 2 });
  else navigator.geolocation.watchPosition(onPos, onErro, { enableHighAccuracy: true, maximumAge: 0, timeout: 30000 });

  // ---------- Registrar ----------
  function tirarFoto() {
    var v = $('video'), c = $('canvas');
    var lado = Math.min(v.videoWidth, v.videoHeight);
    if (!lado) return null;
    var t = Math.round(Math.min(640, lado));
    c.width = t; c.height = t;
    c.getContext('2d').drawImage(v, (v.videoWidth - lado) / 2, (v.videoHeight - lado) / 2, lado, lado, 0, 0, t, t);
    var url = c.toDataURL('image/jpeg', 0.8);
    return url.indexOf('data:image/jpeg') === 0 && url.length > 3000 ? url : null;
  }

  $('bater').addEventListener('click', function () {
    if (!pos || !camOk || enviando) return;
    $('resultado').innerHTML = '';

    // Câmera desligada pelo celular? Religa e pede para tocar de novo.
    var foto = cameraViva() ? tirarFoto() : null;
    if (!foto) {
      iniciarCamera().then(function (ok) {
        if (ok) mostrarErro('A câmera estava desligada e foi reativada. <b>Toque em Registrar de novo.</b>');
      });
      return;
    }

    enviando = true; atualizarBotao();
    var btn = $('bater'), textoOriginal = btn.textContent;
    btn.textContent = 'Registrando…';

    fetch('api/marcar.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': P.csrf },
      body: JSON.stringify({ foto: foto, lat: pos.lat, lng: pos.lng, precisao: pos.precisao })
    })
      .then(function (r) {
        return r.text().then(function (txt) {
          var dados = null;
          try { dados = JSON.parse(txt); } catch (e) { /* resposta não é JSON */ }
          if (!dados) throw { codigo: r.status, msg: 'O servidor respondeu com um erro (código ' + r.status + '). Tente de novo; se continuar, avise a administração.' };
          if (!dados.ok) throw { codigo: r.status, msg: dados.erro || 'Erro ao registrar.' };
          return dados;
        });
      })
      .then(function (r) {
        var k = r.comprovante;
        $('resultado').innerHTML =
          '<div class="comprovante"><h3>✅ ' + k.tipo + ' registrada</h3>' +
          '<p class="grande">' + k.hora + '</p><p>' + k.data + ' · ' + k.clinica + ' (' + k.distancia + ')</p>' +
          '<p class="miudo">' + k.nome + ' · CPF ' + k.cpf + '<br>Comprovante nº ' + k.nsr + ' · código ' + k.hash + '</p>' +
          '<img src="' + foto + '" alt="Selfie"></div>';
        btn.textContent = 'Ponto registrado';
        setTimeout(function () { location.reload(); }, 8000);
      })
      .catch(function (e) {
        var msg = (e && e.msg) || 'Sem conexão com a internet. Verifique o Wi-Fi ou os dados móveis e tente de novo.';
        // Sessão expirada (401) ou página antiga (403): oferece entrar de novo
        if (e && (e.codigo === 401 || e.codigo === 403)) {
          msg += '<br><button class="btn" style="margin-top:.6rem" onclick="location.reload()">Entrar novamente</button>';
        }
        mostrarErro(msg);
        btn.textContent = textoOriginal; enviando = false; atualizarBotao();
      });
  });
})();
