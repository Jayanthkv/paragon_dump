/* Paragon admin helpers (jQuery). */
window.pg = window.pg || {};

pg.esc = function (v) {
  return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
  });
};

/**
 * Searchable dropdown on a text input inside a .pg-combo wrapper.
 * opts.items(): [{ value, label, sub, chip, chipClass }]
 * opts.onPick(item|null) runs when an item is chosen or the choice is cleared.
 * Returns { set(value), get(), refresh(), enable(bool) }.
 */
pg.combo = function (wrapper, opts) {
  var $w = $(wrapper);
  var $in = $w.find('input.pg-input');
  var $list = $('<div class="pg-combo-list" role="listbox"></div>').attr('id', $in.attr('id') + '-list').appendTo($w);
  var $clear = $('<button type="button" class="pg-combo-clear" aria-label="Clear">&times;</button>').appendTo($w);
  var selected = null;
  var shown = [];
  var active = -1;

  $in.attr({ role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': $list.attr('id'), autocomplete: 'off' });

  function label(item) { return item ? item.label + (item.after ? '  ·  ' + item.after : '') : ''; }

  function render(query) {
    var q = (query || '').trim().toLowerCase();
    shown = opts.items().filter(function (it) {
      return !q || (it.label + ' ' + (it.after || '') + ' ' + (it.sub || '')).toLowerCase().indexOf(q) !== -1;
    });
    active = shown.length ? 0 : -1;
    if (!shown.length) {
      $list.html('<div class="pg-opt-empty">' + pg.esc(opts.empty || 'Nothing matches') + '</div>');
      return;
    }
    $list.html(shown.map(function (it, i) {
      return '<div class="pg-opt' + (i === active ? ' active' : '') + '" role="option" id="' + $list.attr('id') + '-' + i + '" data-i="' + i + '">' +
        '<span class="pg-opt-main"><span>' + pg.esc(it.label) + (it.after ? ' <span class="pg-opt-sub pg-mono">' + pg.esc(it.after) + '</span>' : '') + '</span>' +
        (it.sub ? '<span class="pg-opt-sub">' + pg.esc(it.sub) + '</span>' : '') + '</span>' +
        (it.chip ? '<span class="pg-chip ' + pg.esc(it.chipClass || '') + '">' + pg.esc(it.chip) + '</span>' : (it.meta ? '<span class="pg-opt-sub">' + pg.esc(it.meta) + '</span>' : '')) +
        '</div>';
    }).join(''));
  }

  function highlight(i) {
    active = i;
    $list.find('.pg-opt').removeClass('active').filter('[data-i="' + i + '"]').addClass('active');
    var el = $list.find('[data-i="' + i + '"]')[0];
    if (el) { el.scrollIntoView({ block: 'nearest' }); $in.attr('aria-activedescendant', el.id); }
  }

  function open() {
    if ($in.prop('disabled')) return;
    $w.addClass('open');
    $in.attr('aria-expanded', 'true').val('');
    render('');
  }

  function close() {
    $w.removeClass('open');
    $in.attr('aria-expanded', 'false').removeAttr('aria-activedescendant').val(label(selected));
  }

  function pick(item) {
    selected = item;
    $w.toggleClass('has-value', !!item);
    close();
    if (opts.onPick) opts.onPick(item);
  }

  $in.on('focus click', function () { if (!$w.hasClass('open')) open(); });
  $in.on('input', function () { if (!$w.hasClass('open')) { $w.addClass('open'); $in.attr('aria-expanded', 'true'); } render($in.val()); });
  $in.on('blur', function () { setTimeout(close, 120); });
  $in.on('keydown', function (e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); if (!$w.hasClass('open')) open(); else if (shown.length) highlight(Math.min(active + 1, shown.length - 1)); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); if (shown.length) highlight(Math.max(active - 1, 0)); }
    else if (e.key === 'Enter') { if ($w.hasClass('open') && active > -1) { e.preventDefault(); pick(shown[active]); } }
    else if (e.key === 'Escape') { close(); }
  });
  $list.on('mousedown', '.pg-opt', function (e) { e.preventDefault(); pick(shown[+$(this).data('i')]); });
  $clear.on('click', function () { pick(null); $in.trigger('focus'); });

  return {
    set: function (value) {
      var it = opts.items().filter(function (x) { return String(x.value) === String(value); })[0] || null;
      selected = it;
      $w.toggleClass('has-value', !!it);
      $in.val(label(it));
      return it;
    },
    get: function () { return selected; },
    enable: function (on) { $in.prop('disabled', !on).attr('placeholder', on ? $in.data('placeholder-on') : $in.data('placeholder-off')); }
  };
};

pg.copy = function (text, btn) {
  function done() { var t = $(btn).text(); $(btn).text('Copied'); setTimeout(function () { $(btn).text(t); }, 1200); }
  if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
  var $t = $('<textarea>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
  $t[0].select(); try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ } $t.remove();
};

/**
 * Top banner with an Undo button and a countdown, shown after a delete.
 * onUndo(done) runs when Undo is pressed; call done(false) if the undo failed.
 */
pg.undo = function (message, seconds, onUndo) {
  $('.pg-undo').remove();
  var left = Math.max(1, Math.round(seconds));
  var $b = $('<div class="pg-undo" role="status" aria-live="polite">' +
    '<span class="pg-undo-msg"></span>' +
    '<button type="button" class="pg-undo-btn">Undo</button>' +
    '<span class="pg-undo-time" aria-hidden="true"></span>' +
    '<button type="button" class="pg-undo-close" aria-label="Dismiss">&times;</button>' +
    '<span class="pg-undo-bar" aria-hidden="true"></span></div>');
  $b.find('.pg-undo-msg').text(message);
  $b.find('.pg-undo-time').text(left + 's');
  $b.find('.pg-undo-bar').css('animation-duration', left + 's');
  $('body').append($b);
  var timer = setInterval(function () {
    left -= 1;
    $b.find('.pg-undo-time').text(left + 's');
    if (left <= 0) { close(); }
  }, 1000);
  function close() { clearInterval(timer); $b.addClass('pg-undo-out'); setTimeout(function () { $b.remove(); }, 250); }
  $b.find('.pg-undo-close').on('click', close);
  $b.find('.pg-undo-btn').on('click', function () {
    clearInterval(timer);
    $(this).prop('disabled', true).text('Undoing…');
    onUndo(function (okay) { if (!okay) { close(); } });
  });
  return { close: close };
};
