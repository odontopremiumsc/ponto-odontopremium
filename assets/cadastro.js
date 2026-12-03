(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var video = $('video'), canvas = $('canvas'), previa = $('previa'), foto = $('foto');

  function mostrarFoto(dataUrl) {
    foto.value = dataUrl;
    previa.src = dataUrl; previa.hidden = false; video.hidden = true; $('cam-msg').hidden = true;
    $('tirar').hidden = true; $('refazer').hidden = false;
  }
  function usarArquivo() {
    // Sem acesso direto à câmera (ex.: navegador antigo): usa a câmera do sistema
    $('cam-msg').textContent = 'Toque no botão abaixo para tirar a selfie.';
    $('tirar').hidden = true; $('arquivo-label').hidden = false;
  }
  // Recorta em quadrado e reduz para 640 px
  function quadrado(fonte, w, h) {
    var lado = Math.min(w, h), t = Math.min(640, lado);
    canvas.width = t; canvas.height = t;
    canvas.getContext('2d').drawImage(fonte, (w - lado) / 2, (h - lado) / 2, lado, lado, 0, 0, t, t);
    return canvas.toDataURL('image/jpeg', 0.85);
  }

  if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 720 } }, audio: false })
      .then(function (s) {
        video.srcObject = s;
        video.onloadedmetadata = function () { $('cam-msg').hidden = true; $('tirar').disabled = false; };
      })
      .catch(usarArquivo);
  } else {
    usarArquivo();
  }

  $('tirar').onclick = function () { mostrarFoto(quadrado(video, video.videoWidth, video.videoHeight)); };
  $('refazer').onclick = function () {
    foto.value = ''; previa.hidden = true;
    if (video.srcObject) { video.hidden = false; $('tirar').hidden = false; $('refazer').hidden = true; }
    else { $('arquivo').click(); }
  };
  $('arquivo').onchange = function () {
    var f = this.files && this.files[0]; if (!f) return;
    var img = new Image();
    img.onload = function () { mostrarFoto(quadrado(img, img.naturalWidth, img.naturalHeight)); URL.revokeObjectURL(img.src); };
    img.src = URL.createObjectURL(f);
  };

  $('form-cadastro').addEventListener('submit', function (e) {
    if (!foto.value) {
      e.preventDefault();
      $('cam-msg').hidden = false; $('cam-msg').textContent = 'Tire a selfie antes de enviar.';
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    $('enviar').disabled = true; $('enviar').textContent = 'Enviando…';
  });
})();
