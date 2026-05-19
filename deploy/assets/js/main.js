// assets/js/main.js — BiblioSys

document.addEventListener('click', function (e) {
  const btn = e.target.closest('[data-confirm]');
  if (!btn) return;
  if (!confirm(btn.getAttribute('data-confirm'))) e.preventDefault();
});

document.addEventListener('error', function (e) {
  const img = e.target;
  if (img.tagName === 'IMG' && !img.dataset.fbk) {
    img.dataset.fbk = '1';
    img.src = 'https://placehold.co/240x360/efe9da/2e4a3a?text=Sin+portada&font=lora';
  }
}, true);
