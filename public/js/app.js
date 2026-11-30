'use strict';

document.documentElement.classList.add('js');

const all = (selector, root = document) => Array.from(root.querySelectorAll(selector));

all('form[data-confirm]').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  });
});

all('[data-swap]').forEach((button) => {
  button.addEventListener('click', () => {
    const from = button.form.elements.from_city;
    const to = button.form.elements.to_city;
    [from.value, to.value] = [to.value, from.value];
  });
});

all('[data-date]').forEach((button) => {
  button.addEventListener('click', () => {
    button.form.elements.date.value = button.dataset.date;
  });
});

all('[data-panel]').forEach((link) => {
  link.addEventListener('click', (event) => {
    const panel = document.getElementById(link.dataset.panel);
    if (!panel) return;
    event.preventDefault();
    panel.hidden = !panel.hidden;
    link.setAttribute('aria-expanded', String(!panel.hidden));
  });
});

all('.seat-form').forEach((form) => {
  const out = form.querySelector('[data-seat]');
  form.addEventListener('change', (event) => {
    if (out && event.target.name === 'seat_no') out.textContent = event.target.value;
  });
});

all('form[data-autosubmit]').forEach((form) => {
  form.addEventListener('change', () => {
    if (window.matchMedia('(min-width: 901px)').matches) form.requestSubmit();
  });
});

all('.fs-item.is-selected').forEach((item) => {
  const strip = item.parentElement;
  strip.scrollLeft = item.offsetLeft - strip.offsetLeft - (strip.clientWidth - item.clientWidth) / 2;
});

const sheet = document.getElementById('filters');
const setSheet = (open) => {
  sheet.classList.toggle('is-open', open);
  document.body.classList.toggle('sheet-on', open);
};
if (sheet) {
  all('[data-sheet-open]').forEach((b) => b.addEventListener('click', () => setSheet(true)));
  all('[data-sheet-close]').forEach((b) => b.addEventListener('click', () => setSheet(false)));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') setSheet(false);
  });
}
