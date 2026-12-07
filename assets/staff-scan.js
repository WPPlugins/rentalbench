(() => {
  const camera = document.querySelector("[data-rb-scan-camera]");
  const script = document.currentScript;
  if (!camera || !script || !navigator.mediaDevices?.getUserMedia) return;

  const decoderUrl = new URL("vendor/qr/decode.js", script.src);
  const form = camera.closest("form");
  const start = camera.querySelector("[data-rb-camera-start]");
  const stop = camera.querySelector("[data-rb-camera-stop]");
  const status = camera.querySelector("[data-rb-camera-status]");
  const video = camera.querySelector("video");
  const canvas = document.createElement("canvas");
  const context = canvas.getContext("2d", { willReadFrequently: true });
  if (!context) return;

  let stream;
  let timer;
  let generation = 0;
  camera.hidden = false;

  function closeCamera() {
    generation += 1;
    clearTimeout(timer);
    stream?.getTracks().forEach((track) => track.stop());
    stream = undefined;
    video.srcObject = null;
    video.hidden = true;
    stop.hidden = true;
    start.disabled = false;
  }

  function readFrame(decode, opened) {
    if (opened !== generation) return;
    if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {
      const scale = Math.min(1, 960 / Math.max(video.videoWidth, video.videoHeight));
      canvas.width = Math.max(1, Math.round(video.videoWidth * scale));
      canvas.height = Math.max(1, Math.round(video.videoHeight * scale));
      context.drawImage(video, 0, 0, canvas.width, canvas.height);
      try {
        const code = decode(context.getImageData(0, 0, canvas.width, canvas.height), {
          effort: 2,
          timeLimit: 35,
        });
        const rental = code.length <= 8192 ? JSON.parse(code) : null;
        if (rental?.type === "gearlenders.stock_item" && typeof rental.item?.id === "string") {
          form.elements.sku.value = "";
          form.elements.payload.value = code;
          closeCamera();
          status.textContent = camera.dataset.rbCameraCaptured;
          form.elements.intent.focus();
          return;
        }
      } catch {
        // Most frames have no decodable rental unit label.
      }
    }
    timer = setTimeout(() => readFrame(decode, opened), 180);
  }

  start.addEventListener("click", async () => {
    const opened = ++generation;
    start.disabled = true;
    stop.hidden = false;
    status.textContent = "";
    try {
      const source = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: { facingMode: { ideal: "environment" } },
      });
      if (opened !== generation) {
        source.getTracks().forEach((track) => track.stop());
        return;
      }
      stream = source;
      const { default: decode } = await import(decoderUrl.href);
      if (opened !== generation) return;
      video.srcObject = stream;
      video.hidden = false;
      await video.play();
      if (opened !== generation) return;
      status.textContent = camera.dataset.rbCameraReady;
      readFrame(decode, opened);
    } catch {
      if (opened !== generation) return;
      closeCamera();
      status.textContent = camera.dataset.rbCameraError;
    }
  });

  stop.addEventListener("click", () => {
    closeCamera();
    status.textContent = "";
    start.focus();
  });
  form.addEventListener("submit", closeCamera);
  window.addEventListener("pagehide", closeCamera);
})();
