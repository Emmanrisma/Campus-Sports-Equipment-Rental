// MOUSE: highlight equipment card
document.querySelectorAll('.item').forEach(card => {
  card.addEventListener('mouseenter', () => card.style.boxShadow = '0 6px 16px rgba(0,0,0,.18)');
  card.addEventListener('mouseleave', () => card.style.boxShadow = '');
});

// KEYBOARD: Esc closes the rent form
document.addEventListener('keydown', e => {
  const modal = document.getElementById('rentModal');
  if (e.key === 'Escape' && modal) modal.style.display = 'none';
});

// FOCUS / BLUR: mark the active field and empty required fields
document.querySelectorAll('input, textarea, select').forEach(field => {
  field.addEventListener('focus', () => field.style.background = '#fff8e6');
  field.addEventListener('blur', () => {
    field.style.background = '';
    field.style.borderColor = field.required && !field.value.trim() ? '#b3261e' : '';
  });
});

// INPUT: character counter
document.querySelectorAll('textarea[maxlength]').forEach(box => {
  const count = document.createElement('small');
  box.after(count);
  box.addEventListener('input', () => count.textContent = box.value.length + ' / ' + box.maxLength);
});

// PROPAGATION: capturing runs first, then target, then bubbling
const grid = document.querySelector('.grid');
if (grid) {
  grid.addEventListener('click', () => console.log('1. Capturing (grid)'), true);
  grid.addEventListener('click', e => {
    if (e.target.tagName === 'BUTTON') console.log('2. Target (button)');
  });
  document.body.addEventListener('click', () => console.log('3. Bubbling (body)'));
}