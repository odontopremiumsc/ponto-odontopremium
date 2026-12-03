(function () {
  'use strict';
  var P = window.PONTO;
  var $ = function (id) { return document.getElementById(id); };
  var offset = P.servidorMs - Date.now();   // relógio sincronizado com o servidor
  var pos = null, camOk = false, enviando = false;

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

  // ---------- Câmera ----------
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    $('cam-msg').textContent = 'Este navegador não permite usar a câmera. Use o Chrome ou o Safari atualizados (o site precisa estar em https).';
  } else {
    var camPronta = false;
    // Se a câmera não responder em 8s (promise travada em webview, câmera ocupada
    // por outro app etc.), mostra uma mensagem em vez de ficar "Abrindo a câmera…" para sempre.
    var timeoutCam = setTimeout(function () {
      if (!camPronta) {
        $('cam-msg').hidden = false;
        $('cam-msg').textContent = 'A câmera não respondeu. Feche outros aplicativos que possam estar usando a câmera, atualize a página (ou abra este link direto no Chrome/Safari, sem ser por dentro de outro aplicativo) e tente de novo.';
      }
    }, 8000);

    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 720 } }, audio: false })
      .then(function (stream) {
        camPronta = true; clearTimeout(timeoutCam);
        $('video').srcObject = stream;
        $('video').onloadedmetadata = function () { camOk = true; $('cam-msg').hidden = true; atualizarBotao(); };
        // Alguns navegadores concedem o stream mas nunca disparam loadedmetadata
        // (autoplay bloqueado etc.) — avisa em vez de travar sem explicação.
        setTimeout(function () {
          if (!camOk) {
            $('cam-msg').hidden = false;
            $('cam-msg').textContent = 'A imagem da câmera não carregou. Atualize a página e tente novamente.';
          }
        }, 6000);
      })
      .catch(function () {
        camPronta = true; clearTimeout(timeoutCam);
        $('cam-msg').hidden = false;
        $('cam-msg').textContent = 'Permita o acesso à câmera para registrar o ponto (toque no cadeado ao lado do endereço do site).';
      });
  }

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
  $('bater').addEventListener('click', function () {
    if (!pos || !camOk || enviando) return;
    enviando = true; atualizarBotao();
    var btn = $('bater'), textoOriginal = btn.textContent;
    btn.textContent = 'Registrando…';

    var v = $('video'), c = $('canvas');
    var lado = Math.min(v.videoWidth, v.videoHeight), escala = Math.min(1, 640 / lado);
    c.width = Math.round(lado * escala); c.height = Math.round(lado * escala);
    c.getContext('2d').drawImage(v, (v.videoWidth - lado) / 2, (v.videoHeight - lado) / 2, lado, lado, 0, 0, c.width, c.height);
    var foto = c.toDataURL('image/jpeg', 0.8);

    fetch('api/marcar.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF': P.csrf },
      body: JSON.stringify({ foto: foto, lat: pos.lat, lng: pos.lng, precisao: pos.precisao })
    })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r.ok) throw new Error(r.erro || 'Erro ao registrar.');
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
        $('resultado').innerHTML = '<div class="alerta erro">' + (e.message || 'Sem conexão. Tente de novo.') + '</div>';
        btn.textContent = textoOriginal; enviando = false; atualizarBotao();
      });
  });
})();
