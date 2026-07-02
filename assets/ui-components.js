/* ui-components.js — Custom Select, Date Picker, Time Picker
   All components wrap the native element (hidden but still in DOM/form).
   Value setters are intercepted so programmatic .value = x updates the UI.
   Native change/input events are fired after user interaction.
   window.initForms(container) initialises all uninitialized elements.        */
(function () {
  'use strict';

  /* ── Proto descriptors (cached once) ──────────────────────────────────── */
  const INPUT_VAL  = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,  'value');
  const SELECT_VAL = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');

  /* ── Instance registries ──────────────────────────────────────────────── */
  const selMap  = new WeakMap();
  const dateMap = new WeakMap();
  const timeMap = new WeakMap();

  /* ── Open-component registry ──────────────────────────────────────────── */
  const openSet = new Set();
  function closeAll(except) {
    openSet.forEach(c => { if (c !== except) c.close(); });
  }

  /* ── Viewport-aware panel positioning (position:fixed) ───────────────── */
  function positionPanel(trigger, panel, matchTriggerWidth) {
    const tr  = trigger.getBoundingClientRect();
    const gap = 6;

    /* for select dropdown: match trigger width */
    if (matchTriggerWidth) panel.style.width = tr.width + 'px';

    const pw = panel.offsetWidth  || tr.width || 280;
    const ph = panel.offsetHeight || 300;

    /* vertical: open below if enough space, else above */
    const spaceBelow = window.innerHeight - tr.bottom;
    const top = (spaceBelow >= ph + gap || spaceBelow >= tr.top)
                ? tr.bottom + gap
                : tr.top - ph - gap;

    /* horizontal: align left; shift left if it clips right edge */
    const left = Math.min(tr.left, window.innerWidth - pw - 4);

    panel.style.top  = Math.max(4, top)  + 'px';
    panel.style.left = Math.max(4, left) + 'px';
  }

  /* Close panels on scroll (but not when scrolling inside a panel itself) */
  window.addEventListener('scroll', (e) => {
    if (e.target && e.target.closest && e.target.closest('.tp-panel,.dp-panel,.cs-dropdown')) return;
    closeAll();
  }, true);
  window.addEventListener('resize', () => closeAll());

  /* ── SVG helpers ──────────────────────────────────────────────────────── */
  const SVG = (d, w=14) =>
    `<svg width="${w}" height="${w}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
  const CHEVRON_D = SVG('<polyline points="6 9 12 15 18 9"/>');
  const CHEVRON_L = SVG('<polyline points="15 18 9 12 15 6"/>');
  const CHEVRON_R = SVG('<polyline points="9 18 15 12 9 6"/>');
  const CALENDAR  = SVG('<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>');
  const CLOCK     = SVG('<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>');
  const X_ICON    = SVG('<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',12);

  const pad2 = n => String(n).padStart(2, '0');

  /* ══════════════════════════════════════════════════════════════════════
     Custom Select
  ═══════════════════════════════════════════════════════════════════════ */
  class CustomSelect {
    constructor(native) {
      this.n = native;
      this._build();
      this._bindEvents();
      this._interceptValue();
      this._sync();
    }

    _build() {
      const n = this.n;
      /* copy width before hiding native */
      const w = n.style.width || n.style.minWidth || '';
      n.style.cssText = 'position:absolute;opacity:0;pointer-events:none;width:1px;height:1px;';

      this.wrap = el('div', 'cs-wrap');
      if (w) this.wrap.style.width = w;

      this.trigger = el('div', 'cs-trigger', { tabIndex: 0, role: 'combobox' });
      this.trigger.setAttribute('aria-expanded', 'false');

      this.display = el('span', 'cs-display muted');
      this.arrow   = el('span', 'cs-arrow');
      this.arrow.innerHTML = CHEVRON_D;
      this.trigger.append(this.display, this.arrow);

      this.dropdown = el('div', 'cs-dropdown', { role: 'listbox' });

      this.searchWrap = el('div', 'cs-search-wrap');
      this.searchInput = el('input', 'cs-search');
      this.searchInput.type = 'text';
      this.searchInput.placeholder = 'Поиск...';
      this.searchInput.setAttribute('autocomplete', 'off');
      this.searchWrap.append(this.searchInput);

      this.list = el('div', 'cs-list');
      this.dropdown.append(this.searchWrap, this.list);
      this.wrap.append(this.trigger, this.dropdown);

      n.parentNode.insertBefore(this.wrap, n);
      this.wrap.append(n);
    }

    _buildOptions() {
      this.list.innerHTML = '';
      this.optEls = [];
      const opts = Array.from(this.n.options);
      opts.forEach(opt => {
        const o = el('div', 'cs-option', { role: 'option' });
        o.dataset.value = opt.value;
        o.dataset.label = opt.text.trim();
        o.textContent = opt.text.trim();
        if (opt.disabled) o.classList.add('disabled');
        o.addEventListener('mousedown', e => {
          e.preventDefault();
          if (!opt.disabled) this._select(opt.value);
        });
        this.list.append(o);
        this.optEls.push(o);
      });
      this.searchWrap.style.display = opts.length > 7 ? '' : 'none';
    }

    _sync() {
      this._buildOptions();
      const idx = this.n.selectedIndex;
      const opt = this.n.options[idx];
      this.optEls.forEach((o, i) => o.classList.toggle('selected', i === idx));
      if (opt && (opt.value !== '' || opt.text.trim())) {
        this.display.textContent = opt.text.trim();
        this.display.classList.toggle('muted', opt.value === '');
      } else {
        this.display.textContent = '';
        this.display.classList.add('muted');
      }
    }

    _select(value) {
      SELECT_VAL.set.call(this.n, value);
      this.n.dispatchEvent(new Event('input',  { bubbles: true }));
      this.n.dispatchEvent(new Event('change', { bubbles: true }));
      this._sync();
      this.close();
    }

    open() {
      if (this.trigger.classList.contains('open')) return;
      closeAll(this);
      openSet.add(this);
      this.searchInput.value = '';
      this._filter('');
      this.trigger.classList.add('open');
      this.trigger.setAttribute('aria-expanded', 'true');
      this.dropdown.classList.add('open');
      requestAnimationFrame(() => positionPanel(this.trigger, this.dropdown, true));
      if (this.searchWrap.style.display !== 'none') {
        setTimeout(() => this.searchInput.focus(), 60);
      }
      const sel = this.list.querySelector('.cs-option.selected');
      if (sel) sel.scrollIntoView({ block: 'nearest' });
    }

    close() {
      this.trigger.classList.remove('open');
      this.trigger.setAttribute('aria-expanded', 'false');
      this.dropdown.classList.remove('open');
      openSet.delete(this);
    }

    _filter(q) {
      const query = q.toLowerCase().trim();
      let any = false;
      this.optEls.forEach(o => {
        const show = !query || o.dataset.label.toLowerCase().includes(query);
        o.classList.toggle('hidden', !show);
        if (show) any = true;
      });
      let empty = this.list.querySelector('.cs-empty');
      if (!any) {
        if (!empty) { empty = el('div', 'cs-empty'); empty.textContent = 'Ничего не найдено'; this.list.append(empty); }
        empty.hidden = false;
      } else if (empty) empty.hidden = true;
    }

    _focusItem(delta) {
      const vis = this.optEls.filter(o => !o.classList.contains('hidden') && !o.classList.contains('disabled'));
      if (!vis.length) return;
      let cur = vis.findIndex(o => o.classList.contains('focused'));
      vis.forEach(o => o.classList.remove('focused'));
      cur = (cur + delta + vis.length) % vis.length;
      vis[cur].classList.add('focused');
      vis[cur].scrollIntoView({ block: 'nearest' });
    }

    _interceptValue() {
      const cs = this;
      Object.defineProperty(this.n, 'value', {
        configurable: true, enumerable: true,
        get() { return SELECT_VAL.get.call(this); },
        set(v) { SELECT_VAL.set.call(this, v); cs._sync(); }
      });
      this.n.focus = () => this.trigger.focus();
    }

    _bindEvents() {
      this.trigger.addEventListener('click', e => { e.stopPropagation(); this.trigger.classList.contains('open') ? this.close() : this.open(); });
      this.trigger.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.trigger.classList.contains('open') ? this.close() : this.open(); }
        else if (e.key === 'ArrowDown') { e.preventDefault(); if (!this.trigger.classList.contains('open')) this.open(); this._focusItem(1); }
        else if (e.key === 'ArrowUp')   { e.preventDefault(); if (!this.trigger.classList.contains('open')) this.open(); this._focusItem(-1); }
        else if (e.key === 'Escape')    { this.close(); this.trigger.focus(); }
      });
      this.searchInput.addEventListener('input', () => this._filter(this.searchInput.value));
      this.searchInput.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown')  { e.preventDefault(); this._focusItem(1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); this._focusItem(-1); }
        else if (e.key === 'Escape')  { this.close(); this.trigger.focus(); }
        else if (e.key === 'Enter') {
          const f = this.list.querySelector('.cs-option.focused');
          if (f) f.dispatchEvent(new MouseEvent('mousedown'));
        }
      });
      this.dropdown.addEventListener('click', e => e.stopPropagation());

      /* Watch native select for programmatic option rebuilds */
      new MutationObserver(() => this._sync())
        .observe(this.n, { childList: true, subtree: true, characterData: true });
    }
  }

  /* ══════════════════════════════════════════════════════════════════════
     Date Picker
  ═══════════════════════════════════════════════════════════════════════ */
  const RU_MON  = ['Январь','Февраль','Март','Апрель','Май','Июнь','Июль','Август','Сентябрь','Октябрь','Ноябрь','Декабрь'];
  const RU_MONS = ['Янв','Фев','Мар','Апр','Май','Июн','Июл','Авг','Сен','Окт','Ноя','Дек'];
  const RU_DAYS = ['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];

  class DatePicker {
    constructor(native) {
      this.n    = native;
      this.vy   = null; // view year
      this.vm   = null; // view month (0-based)
      this.mode = 'day';
      this._build();
      this._bindEvents();
      this._interceptValue();
      this._syncDisplay();
    }

    _build() {
      const n = this.n;
      const w = n.style.width || n.style.minWidth || '';
      n.style.cssText = 'position:absolute;opacity:0;pointer-events:none;width:1px;height:1px;';

      this.wrap = el('div', 'dp-wrap');
      if (w) this.wrap.style.width = w;

      this.trigger = el('div', 'dp-trigger', { tabIndex: 0 });

      this.display = el('input', 'dp-display');
      this.display.type = 'text';
      this.display.readOnly = true;
      this.display.placeholder = 'Выберите дату';

      this.clearEl = el('span', 'dp-clear');
      this.clearEl.innerHTML = X_ICON;
      this.clearEl.title = 'Очистить';
      this.clearEl.style.display = 'none';

      this.iconEl = el('span', 'dp-icon');
      this.iconEl.innerHTML = CALENDAR;

      this.trigger.append(this.display, this.clearEl, this.iconEl);

      this.panel = el('div', 'dp-panel');

      const hdr = el('div', 'dp-header');
      this.prevBtn  = navBtn(CHEVRON_L);
      this.titleEl  = el('div', 'dp-title');
      this.nextBtn  = navBtn(CHEVRON_R);
      hdr.append(this.prevBtn, this.titleEl, this.nextBtn);

      this.body = el('div', 'dp-body');

      const ftr = el('div', 'dp-footer');
      this.todayBtn = el('button', 'dp-today-btn');
      this.todayBtn.type = 'button';
      this.todayBtn.textContent = 'Сегодня';
      ftr.append(this.todayBtn);

      this.panel.append(hdr, this.body, ftr);
      this.wrap.append(this.trigger, this.panel);
      n.parentNode.insertBefore(this.wrap, n);
      this.wrap.append(n);
    }

    _syncDisplay() {
      const v = this.n.value;
      if (v) {
        const [y, m, d] = v.split('-').map(Number);
        this.display.value = `${pad2(d)}.${pad2(m)}.${y}`;
        this.clearEl.style.display = '';
        this.vy = y; this.vm = m - 1;
      } else {
        this.display.value = '';
        this.clearEl.style.display = 'none';
      }
    }

    _setNative(val) {
      INPUT_VAL.set.call(this.n, val);
      this.n.dispatchEvent(new Event('input',  { bubbles: true }));
      this.n.dispatchEvent(new Event('change', { bubbles: true }));
    }

    _selectDate(y, m, d) {
      const min = this.n.getAttribute('min');
      const max = this.n.getAttribute('max');
      const ds  = `${y}-${pad2(m+1)}-${pad2(d)}`;
      if (min && ds < min) return;
      if (max && ds > max) return;
      this._setNative(ds);
      this._syncDisplay();
      this.close();
    }

    _clearDate() {
      this._setNative('');
      this._syncDisplay();
    }

    /* ── Render calendar ── */
    _renderDay() {
      const today  = new Date();
      const y = this.vy, m = this.vm;
      this.titleEl.textContent = RU_MON[m] + ' ' + y;

      let html = '<div class="dp-weekdays">' + RU_DAYS.map(d => `<span>${d}</span>`).join('') + '</div>';
      html += '<div class="dp-days">';

      const first    = new Date(y, m, 1).getDay();
      const offset   = (first + 6) % 7;
      const inMonth  = new Date(y, m + 1, 0).getDate();
      const inPrev   = new Date(y, m,     0).getDate();
      const selVal   = this.n.value;
      const minVal   = this.n.getAttribute('min') || '';
      const maxVal   = this.n.getAttribute('max') || '';
      const [sy, sm, sd] = selVal ? selVal.split('-').map(Number) : [0,0,0];

      for (let i = offset - 1; i >= 0; i--)
        html += `<div class="dp-day other-month">${inPrev - i}</div>`;

      for (let d = 1; d <= inMonth; d++) {
        const ds    = `${y}-${pad2(m+1)}-${pad2(d)}`;
        const isTod = d === today.getDate() && m === today.getMonth() && y === today.getFullYear();
        const isSel = selVal && d === sd && m + 1 === sm && y === sy;
        const isDis = (minVal && ds < minVal) || (maxVal && ds > maxVal);
        const cls   = ['dp-day', isTod && 'today', isSel && 'selected', isDis && 'disabled'].filter(Boolean).join(' ');
        html += `<div class="${cls}" data-y="${y}" data-m="${m}" data-d="${d}">${d}</div>`;
      }

      const total = Math.ceil((offset + inMonth) / 7) * 7;
      for (let d = 1; d <= total - offset - inMonth; d++)
        html += `<div class="dp-day other-month">${d}</div>`;

      html += '</div>';
      this.body.innerHTML = html;

      this.body.querySelectorAll('.dp-day[data-d]').forEach(el => {
        el.addEventListener('click', () => this._selectDate(+el.dataset.y, +el.dataset.m, +el.dataset.d));
      });
    }

    _renderMonth() {
      this.titleEl.textContent = this.vy;
      const selM = this.n.value ? parseInt(this.n.value.split('-')[1]) - 1 : -1;
      let html = '<div class="dp-grid-view">';
      RU_MONS.forEach((mn, i) => {
        html += `<div class="dp-grid-item${i === selM ? ' cur' : ''}" data-mi="${i}">${mn}</div>`;
      });
      html += '</div>';
      this.body.innerHTML = html;
      this.body.querySelectorAll('.dp-grid-item').forEach(el => {
        el.addEventListener('click', () => { this.vm = +el.dataset.mi; this.mode = 'day'; this._renderDay(); });
      });
    }

    _renderYear() {
      const base = this.vy - (this.vy % 20);
      this.titleEl.textContent = `${base} – ${base + 19}`;
      let html = '<div class="dp-grid-view">';
      for (let y = base; y < base + 20; y++) {
        html += `<div class="dp-grid-item${y === this.vy ? ' cur' : ''}" data-yr="${y}">${y}</div>`;
      }
      html += '</div>';
      this.body.innerHTML = html;
      this.body.querySelectorAll('.dp-grid-item').forEach(el => {
        el.addEventListener('click', () => { this.vy = +el.dataset.yr; this.mode = 'month'; this._renderMonth(); });
      });
    }

    _render() {
      if (this.mode === 'day')   this._renderDay();
      if (this.mode === 'month') this._renderMonth();
      if (this.mode === 'year')  this._renderYear();
    }

    _navigate(delta) {
      if (this.mode === 'day') {
        this.vm += delta;
        if (this.vm > 11) { this.vm = 0;  this.vy++; }
        if (this.vm <  0) { this.vm = 11; this.vy--; }
        this._renderDay();
      } else if (this.mode === 'year') {
        this.vy += delta * 20; this._renderYear();
      } else if (this.mode === 'month') {
        this.vy += delta; this._renderMonth();
      }
    }

    open() {
      if (this.panel.classList.contains('open')) return;
      closeAll(this); openSet.add(this);
      const now = new Date();
      const v   = this.n.value;
      if (v) { const [y,m] = v.split('-').map(Number); this.vy = y; this.vm = m - 1; }
      else   { this.vy = now.getFullYear(); this.vm = now.getMonth(); }
      this.mode = 'day';
      this._render();
      this.trigger.classList.add('open');
      this.panel.classList.add('open');
      requestAnimationFrame(() => positionPanel(this.trigger, this.panel));
    }

    close() {
      this.trigger.classList.remove('open');
      this.panel.classList.remove('open');
      openSet.delete(this);
    }

    _interceptValue() {
      const dp = this;
      Object.defineProperty(this.n, 'value', {
        configurable: true, enumerable: true,
        get() { return INPUT_VAL.get.call(this); },
        set(v) { INPUT_VAL.set.call(this, v); dp._syncDisplay(); }
      });
    }

    _bindEvents() {
      this.trigger.addEventListener('click', e => {
        if (this.clearEl.contains(e.target)) return;
        e.stopPropagation();
        this.panel.classList.contains('open') ? this.close() : this.open();
      });
      this.clearEl.addEventListener('click', e => { e.stopPropagation(); this._clearDate(); });
      this.prevBtn.addEventListener('click', e => { e.stopPropagation(); this._navigate(-1); });
      this.nextBtn.addEventListener('click', e => { e.stopPropagation(); this._navigate(1);  });
      this.titleEl.addEventListener('click', e => {
        e.stopPropagation();
        this.mode = this.mode === 'day' ? 'month' : this.mode === 'month' ? 'year' : 'day';
        this._render();
      });
      this.todayBtn.addEventListener('click', e => {
        e.stopPropagation();
        const t = new Date();
        this.vy = t.getFullYear(); this.vm = t.getMonth();
        this._selectDate(t.getFullYear(), t.getMonth(), t.getDate());
      });
      this.panel.addEventListener('click', e => e.stopPropagation());
      this.trigger.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.open(); }
        else if (e.key === 'Escape') this.close();
      });
    }
  }

  /* ══════════════════════════════════════════════════════════════════════
     Month Picker  (for <input type="month">)
  ═══════════════════════════════════════════════════════════════════════ */
  class MonthPicker {
    constructor(native) {
      this.n  = native;
      this.vy = new Date().getFullYear();
      this._build();
      this._bindEvents();
      this._interceptValue();
      this._syncDisplay();
    }

    _build() {
      const n = this.n;
      const w = n.style.width || n.style.minWidth || '';
      n.style.cssText = 'position:absolute;opacity:0;pointer-events:none;width:1px;height:1px;';

      this.wrap    = el('div', 'dp-wrap');
      if (w) this.wrap.style.width = w;
      this.trigger = el('div', 'dp-trigger', { tabIndex: 0 });
      this.display = el('input', 'dp-display');
      this.display.type = 'text'; this.display.readOnly = true;
      this.display.placeholder = 'Выберите месяц';
      this.iconEl  = el('span', 'dp-icon'); this.iconEl.innerHTML = CALENDAR;
      this.trigger.append(this.display, this.iconEl);

      this.panel   = el('div', 'dp-panel');
      const hdr    = el('div', 'dp-header');
      this.prevBtn = navBtn(CHEVRON_L);
      this.titleEl = el('div', 'dp-title');
      this.nextBtn = navBtn(CHEVRON_R);
      hdr.append(this.prevBtn, this.titleEl, this.nextBtn);
      this.body    = el('div');
      this.panel.append(hdr, this.body);
      this.wrap.append(this.trigger, this.panel);
      n.parentNode.insertBefore(this.wrap, n);
      this.wrap.append(n);
    }

    _syncDisplay() {
      const v = this.n.value;
      if (v) {
        const [y, m] = v.split('-').map(Number);
        this.display.value = `${RU_MONS[m-1]} ${y}`;
        this.vy = y;
      } else {
        this.display.value = '';
      }
    }

    _selectMonth(y, m) {
      INPUT_VAL.set.call(this.n, `${y}-${pad2(m)}`);
      this.n.dispatchEvent(new Event('input',  { bubbles: true }));
      this.n.dispatchEvent(new Event('change', { bubbles: true }));
      this._syncDisplay(); this.close();
    }

    _render() {
      this.titleEl.textContent = this.vy;
      const v    = this.n.value;
      const selM = v ? parseInt(v.split('-')[1]) : 0;
      const selY = v ? parseInt(v.split('-')[0]) : 0;
      let html = '<div class="dp-grid-view">';
      RU_MONS.forEach((mn, i) => {
        const m = i + 1;
        const cur = m === selM && this.vy === selY;
        html += `<div class="dp-grid-item${cur?' cur':''}" data-m="${m}">${mn}</div>`;
      });
      html += '</div>';
      this.body.innerHTML = html;
      this.body.querySelectorAll('.dp-grid-item').forEach(el => {
        el.addEventListener('click', () => this._selectMonth(this.vy, +el.dataset.m));
      });
    }

    open() {
      if (this.panel.classList.contains('open')) return;
      closeAll(this); openSet.add(this);
      this._render();
      this.trigger.classList.add('open'); this.panel.classList.add('open');
      requestAnimationFrame(() => positionPanel(this.trigger, this.panel));
    }

    close() {
      this.trigger.classList.remove('open'); this.panel.classList.remove('open');
      openSet.delete(this);
    }

    _interceptValue() {
      const mp = this;
      Object.defineProperty(this.n, 'value', {
        configurable: true, enumerable: true,
        get() { return INPUT_VAL.get.call(this); },
        set(v) { INPUT_VAL.set.call(this, v); mp._syncDisplay(); }
      });
    }

    _bindEvents() {
      this.trigger.addEventListener('click', e => { e.stopPropagation(); this.panel.classList.contains('open') ? this.close() : this.open(); });
      this.prevBtn.addEventListener('click', e => { e.stopPropagation(); this.vy--; this._render(); });
      this.nextBtn.addEventListener('click', e => { e.stopPropagation(); this.vy++; this._render(); });
      this.panel.addEventListener('click', e => e.stopPropagation());
      this.trigger.addEventListener('keydown', e => {
        if (e.key === 'Enter') this.open();
        else if (e.key === 'Escape') this.close();
      });
    }
  }

  /* ══════════════════════════════════════════════════════════════════════
     Time Picker
  ═══════════════════════════════════════════════════════════════════════ */
  class TimePicker {
    constructor(native) {
      this.n    = native;
      this.selH = null;
      this.selM = null;
      this._build();
      this._renderColumns();
      this._bindEvents();
      this._interceptValue();
      this._syncDisplay();
    }

    _build() {
      const n = this.n;
      const w = n.style.width || n.style.minWidth || '';
      n.style.cssText = 'position:absolute;opacity:0;pointer-events:none;width:1px;height:1px;';

      this.wrap = el('div', 'tp-wrap');
      if (w) this.wrap.style.width = w;

      this.trigger = el('div', 'tp-trigger', { tabIndex: 0 });
      this.display = el('input', 'tp-display');
      this.display.type = 'text'; this.display.readOnly = true;
      this.display.placeholder = '--:--';
      this.clearEl = el('span', 'tp-clear'); this.clearEl.innerHTML = X_ICON;
      this.clearEl.title = 'Очистить'; this.clearEl.style.display = 'none';
      this.iconEl  = el('span', 'tp-icon'); this.iconEl.innerHTML = CLOCK;
      this.trigger.append(this.display, this.clearEl, this.iconEl);

      this.panel = el('div', 'tp-panel');

      /* column labels */
      const lblRow = el('div', 'tp-col-labels');
      const lH = el('div','tp-col-label'); lH.textContent = 'ЧЧ';
      const lS = el('div','tp-col-sep-lbl');
      const lM = el('div','tp-col-label'); lM.textContent = 'ММ';
      lblRow.append(lH, lS, lM);

      /* columns */
      const cols = el('div', 'tp-cols');
      this.hCol  = el('div', 'tp-col');
      this.sep   = el('div', 'tp-sep'); this.sep.textContent = ':';
      this.mCol  = el('div', 'tp-col');
      cols.append(this.hCol, this.sep, this.mCol);

      /* footer */
      const ftr = el('div', 'tp-footer');
      this.nowBtn = el('button', 'tp-now-btn'); this.nowBtn.type = 'button'; this.nowBtn.textContent = 'Сейчас';
      this.okBtn  = el('button', 'tp-ok-btn');  this.okBtn.type  = 'button'; this.okBtn.textContent  = 'OK';
      ftr.append(this.nowBtn, this.okBtn);

      this.panel.append(lblRow, cols, ftr);
      this.wrap.append(this.trigger, this.panel);
      n.parentNode.insertBefore(this.wrap, n);
      this.wrap.append(n);
    }

    _renderColumns() {
      this.hCol.innerHTML = '';
      this.mCol.innerHTML = '';
      for (let h = 0; h < 24; h++) {
        const o = el('div', 'tp-item' + (h === this.selH ? ' selected' : ''));
        o.textContent = pad2(h); o.dataset.h = h;
        o.addEventListener('click', () => { this.selH = h; this._highlight(); this._updateStagingDisplay(); });
        this.hCol.append(o);
      }
      for (let m = 0; m < 60; m++) {
        const o = el('div', 'tp-item' + (m === this.selM ? ' selected' : ''));
        o.textContent = pad2(m); o.dataset.m = m;
        o.addEventListener('click', () => { this.selM = m; this._highlight(); this._updateStagingDisplay(); });
        this.mCol.append(o);
      }
    }

    _highlight() {
      this.hCol.querySelectorAll('.tp-item').forEach(o => o.classList.toggle('selected', +o.dataset.h === this.selH));
      this.mCol.querySelectorAll('.tp-item').forEach(o => o.classList.toggle('selected', +o.dataset.m === this.selM));
    }

    _scrollToSelected(smooth = false) {
      const beh = smooth ? 'smooth' : 'instant';
      const sh  = this.hCol.querySelector('.tp-item.selected');
      const sm  = this.mCol.querySelector('.tp-item.selected');
      if (sh) sh.scrollIntoView({ block: 'center', behavior: beh });
      if (sm) sm.scrollIntoView({ block: 'center', behavior: beh });
    }

    _updateStagingDisplay() {
      if (this.selH !== null && this.selM !== null)
        this.display.value = `${pad2(this.selH)}:${pad2(this.selM)}`;
    }

    _syncDisplay() {
      const v = this.n.value;
      if (v) {
        this.display.value = v.slice(0, 5);
        this.clearEl.style.display = '';
      } else {
        this.display.value = '';
        this.clearEl.style.display = 'none';
      }
    }

    _commit() {
      if (this.selH === null || this.selM === null) { this.close(); return; }
      const val = `${pad2(this.selH)}:${pad2(this.selM)}`;
      INPUT_VAL.set.call(this.n, val);
      this.n.dispatchEvent(new Event('input',  { bubbles: true }));
      this.n.dispatchEvent(new Event('change', { bubbles: true }));
      this.close();
    }

    _clearTime() {
      this.selH = null; this.selM = null;
      INPUT_VAL.set.call(this.n, '');
      this.n.dispatchEvent(new Event('input',  { bubbles: true }));
      this.n.dispatchEvent(new Event('change', { bubbles: true }));
      this._syncDisplay();
    }

    open() {
      if (this.panel.classList.contains('open')) return;
      closeAll(this); openSet.add(this);
      const v = this.n.value;
      if (v) { const [h, m] = v.split(':').map(Number); this.selH = h; this.selM = m; }
      this._highlight();
      this.trigger.classList.add('open'); this.panel.classList.add('open');
      requestAnimationFrame(() => {
        positionPanel(this.trigger, this.panel);
        this._scrollToSelected(false);
      });
    }

    close() {
      this.trigger.classList.remove('open'); this.panel.classList.remove('open');
      this._syncDisplay(); // reset display to committed value
      openSet.delete(this);
    }

    _interceptValue() {
      const tp = this;
      Object.defineProperty(this.n, 'value', {
        configurable: true, enumerable: true,
        get() { return INPUT_VAL.get.call(this); },
        set(v) { INPUT_VAL.set.call(this, v); tp._syncDisplay(); }
      });
    }

    _bindEvents() {
      this.trigger.addEventListener('click', e => {
        if (this.clearEl.contains(e.target)) return;
        e.stopPropagation();
        this.panel.classList.contains('open') ? this.close() : this.open();
      });
      this.clearEl.addEventListener('click', e => { e.stopPropagation(); this._clearTime(); });
      this.nowBtn.addEventListener('click', e => {
        e.stopPropagation();
        const now = new Date();
        this.selH = now.getHours(); this.selM = now.getMinutes();
        this._highlight(); this._scrollToSelected(true); this._updateStagingDisplay();
      });
      this.okBtn.addEventListener('click', e => { e.stopPropagation(); this._commit(); });
      this.panel.addEventListener('click', e => e.stopPropagation());
      this.trigger.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.open(); }
        else if (e.key === 'Escape') this.close();
      });
    }
  }

  /* ── Helper: create element ───────────────────────────────────────────── */
  function el(tag, cls, props) {
    const e = document.createElement(tag);
    if (cls)   e.className = cls;
    if (props) Object.assign(e, props);
    return e;
  }
  function navBtn(html) {
    const b = el('button', 'dp-nav-btn'); b.type = 'button'; b.innerHTML = html; return b;
  }

  /* ── Initialiser ──────────────────────────────────────────────────────── */
  function initForms(container) {
    const root = container || document;
    root.querySelectorAll?.('select:not([data-no-custom]):not(.cs-initialised)')
      .forEach(n => { if (!selMap.has(n)) { selMap.set(n, new CustomSelect(n)); n.classList.add('cs-initialised'); } });
    root.querySelectorAll?.('input[type="date"]:not([data-no-custom]):not(.dp-initialised)')
      .forEach(n => { if (!dateMap.has(n)) { dateMap.set(n, new DatePicker(n)); n.classList.add('dp-initialised'); } });
    root.querySelectorAll?.('input[type="time"]:not([data-no-custom]):not(.tp-initialised)')
      .forEach(n => { if (!timeMap.has(n)) { timeMap.set(n, new TimePicker(n)); n.classList.add('tp-initialised'); } });
    root.querySelectorAll?.('input[type="month"]:not([data-no-custom]):not(.dp-initialised)')
      .forEach(n => { if (!dateMap.has(n)) { dateMap.set(n, new MonthPicker(n)); n.classList.add('dp-initialised'); } });
  }

  /* ── Close on outside click ───────────────────────────────────────────── */
  document.addEventListener('click', () => closeAll());

  /* ── Auto-init on DOMContentLoaded ───────────────────────────────────── */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initForms());
  } else {
    initForms();
  }

  /* ── MutationObserver: auto-init dynamically injected elements ────────── */
  let _moLock = false;
  new MutationObserver(muts => {
    if (_moLock) return;
    for (const m of muts) {
      for (const node of m.addedNodes) {
        if (node.nodeType !== 1) continue;
        /* skip nodes inside our own wrappers */
        if (node.closest && node.closest('.cs-wrap,.dp-wrap,.tp-wrap')) continue;
        _moLock = true;
        initForms(node);
        /* also check the node itself */
        if (node.matches) {
          if (node.matches('select:not([data-no-custom]):not(.cs-initialised)')  && !selMap.has(node))  { selMap.set(node,  new CustomSelect(node));  node.classList.add('cs-initialised'); }
          if (node.matches('input[type="date"]:not([data-no-custom]):not(.dp-initialised)') && !dateMap.has(node)) { dateMap.set(node, new DatePicker(node)); node.classList.add('dp-initialised'); }
          if (node.matches('input[type="time"]:not([data-no-custom]):not(.tp-initialised)') && !timeMap.has(node)) { timeMap.set(node, new TimePicker(node)); node.classList.add('tp-initialised'); }
          if (node.matches('input[type="month"]:not([data-no-custom]):not(.dp-initialised)') && !dateMap.has(node)) { dateMap.set(node, new MonthPicker(node)); node.classList.add('dp-initialised'); }
        }
        _moLock = false;
      }
    }
  }).observe(document.body, { childList: true, subtree: true });

  /* ── Public API ───────────────────────────────────────────────────────── */
  window.initForms = initForms;

})();
