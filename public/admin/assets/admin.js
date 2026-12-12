(function () {
  'use strict';

  window.adminToast = function (message, variant) {
    const container = document.getElementById('toastContainer');
    if (!container || !window.bootstrap) return;
    const el = document.createElement('div');
    el.className = 'toast align-items-center border-0 text-bg-' + (variant || 'success');
    el.setAttribute('role', 'alert');
    el.setAttribute('aria-live', 'assertive');
    el.setAttribute('aria-atomic', 'true');
    el.innerHTML =
      '<div class="d-flex">' +
      '<div class="toast-body"></div>' +
      '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>' +
      '</div>';
    el.querySelector('.toast-body').textContent = message;
    container.appendChild(el);
    el.addEventListener('hidden.bs.toast', function () { el.remove(); });
    bootstrap.Toast.getOrCreateInstance(el, { delay: 4500 }).show();
  };

  document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.classList.contains('admin-form')) return;

    const missing = [];
    const seenPairs = new Set();
    form.querySelectorAll('[data-lang-pair]').forEach(function (field) {
      const pair = field.dataset.langPair;
      if (!pair || seenPairs.has(pair)) return;
      seenPairs.add(pair);

      const group = Array.from(form.querySelectorAll('[data-lang-pair]')).filter(function (candidate) {
        return candidate.dataset.langPair === pair;
      });
      const hasValue = group.some(function (candidate) {
        return typeof candidate.value === 'string' && candidate.value.trim() !== '';
      });
      if (!hasValue && group.length > 0) {
        missing.push(group[0]);
      }
    });

    form.querySelectorAll('[required]:not([data-lang-pair])').forEach(function (field) {
      if (typeof field.value === 'string' && field.value.trim() === '') {
        missing.push(field);
      }
    });

    if (missing.length === 0) return;

    event.preventDefault();
    const first = missing[0];
    const section = first.closest('[data-form-lang]');
    if (section) {
      const lang = section.dataset.formLang;
      if (lang && form.dataset.activeLang !== lang) {
        window.setFormLang(lang);
      }
    }
    if (typeof first.focus === 'function') first.focus();

    const message = (window.ADMIN_I18N && window.ADMIN_I18N.requiredData)
      || 'Required data is missing. Please fill at least one language.';
    window.adminToast(message, 'danger');
  });

  window.setFormLang = function (lang) {
    const form = document.querySelector('.admin-form');
    if (form) form.dataset.activeLang = lang;
    document.querySelectorAll('[data-form-lang-btn]').forEach(function (btn) {
      btn.classList.toggle('active', btn.dataset.formLangBtn === lang);
    });
    document.querySelectorAll('.admin-form [data-lang-label]').forEach(function (span) {
      span.hidden = span.dataset.langLabel !== lang;
    });
    document.querySelectorAll('.admin-form [data-pl-en]').forEach(function (el) {
      el.placeholder = lang === 'mm' ? (el.dataset.plMm || el.dataset.plEn) : el.dataset.plEn;
    });
  };

  window.addAttrRow = function () {
    const box = document.getElementById('customAttrs');
    if (!box) return;
    const i18n = window.ADMIN_I18N || {};
    const row = document.createElement('div');
    row.className = 'row g-2 mb-2 align-items-start attr-row';
    row.innerHTML =
      '<div class="col"><input class="form-control" name="attr_key[]" list="attrKeySuggestions"></div>' +
      '<div class="col">' +
      '<div data-lang-label="en"><input class="form-control" name="attr_value_en[]"></div>' +
      '<div data-lang-label="mm"><input class="form-control" name="attr_value_mm[]"></div>' +
      '</div>' +
      '<div class="col-auto"><button type="button" class="btn btn-outline-danger btn-sm attr-remove" aria-label="Remove row">&times;</button></div>';
    const inputs = row.querySelectorAll('input');
    inputs[0].placeholder = i18n.attrKey || 'Key';
    inputs[0].setAttribute('aria-label', i18n.attrKey || 'Key');
    inputs[1].placeholder = i18n.attrValueEn || 'Value';
    inputs[1].setAttribute('aria-label', i18n.attrValueEn || 'Value');
    inputs[2].placeholder = i18n.attrValueMm || 'တန်ဖိုး';
    inputs[2].setAttribute('aria-label', i18n.attrValueMm || 'တန်ဖိုး');
    const lang = (document.querySelector('.admin-form') || {}).dataset || {};
    const active = lang.activeLang || document.documentElement.lang || 'en';
    row.querySelectorAll('[data-lang-label]').forEach(function (div) {
      div.hidden = div.dataset.langLabel !== active;
    });
    box.appendChild(row);
    inputs[0].focus();
  };

  window.moveImage = function (btn, direction) {
    const row = btn.closest('.image-row');
    if (!row) return;
    const list = row.parentElement;
    if (direction < 0 && row.previousElementSibling) {
      list.insertBefore(row, row.previousElementSibling);
    } else if (direction > 0 && row.nextElementSibling) {
      list.insertBefore(row.nextElementSibling, row);
    }
  };

  window.initExhibitForm = function () {
    const form = document.querySelector('#formModal .admin-form');
    if (!form) return;

    // The form language follows the global admin language on each open
    setFormLang(document.documentElement.lang || 'en');

    const list = form.querySelector('#imageList');
    if (list) {
      let dragged = null;
      list.querySelectorAll('.image-row').forEach(function (row) {
        row.addEventListener('dragstart', function (e) {
          dragged = row;
          row.classList.add('dragging');
          if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
        });
        row.addEventListener('dragend', function () {
          row.classList.remove('dragging');
          dragged = null;
        });
        row.addEventListener('dragover', function (e) {
          e.preventDefault();
          if (!dragged || dragged === row) return;
          const rect = row.getBoundingClientRect();
          const after = (e.clientY - rect.top) > rect.height / 2;
          list.insertBefore(dragged, after ? row.nextSibling : row);
        });
      });
    }

    form.querySelectorAll('.remove-toggle input').forEach(function (box) {
      const sync = function () {
        const row = box.closest('.image-row');
        if (row) row.classList.toggle('to-remove', box.checked);
      };
      box.addEventListener('change', sync);
      sync();
    });

    form.addEventListener('click', function (e) {
      const btn = e.target.closest('.attr-remove');
      if (btn) btn.closest('.attr-row').remove();
    });

    form.addEventListener('submit', function (e) {
      const active = form.dataset.activeLang || 'en';
      const inactive = active === 'en' ? 'mm' : 'en';
      const hiddenRequired = form.querySelectorAll(
        '[data-form-lang="' + inactive + '"] [required]'
      );
      for (const el of hiddenRequired) {
        if (el.value.trim() === '') {
          e.preventDefault();
          setFormLang(inactive);
          el.focus();
          return;
        }
      }
      const idField = form.querySelector('input[type="hidden"][name="id"]');
      const isEdit = idField && parseInt(idField.value, 10) > 0;
      const files = form.querySelector('input[type="file"][name="images[]"]');
      const newCount = files && files.files ? files.files.length : 0;
      const keptRows = form.querySelectorAll('.image-row:not(.to-remove)').length;
      if (!isEdit && newCount === 0 && keptRows === 0) {
        e.preventDefault();
        const i18n = window.ADMIN_I18N || {};
        adminToast(i18n.imageRequired || 'Please add at least one image.', 'danger');
      }
    });

    const fileInput = form.querySelector('input[type="file"][name="images[]"]');
    const previewBox = document.getElementById('newImagePreviews');
    if (fileInput && previewBox) {
      const renderPreviews = function () {
        previewBox.innerHTML = '';
        Array.from(fileInput.files).forEach(function (file, idx) {
          const item = document.createElement('div');
          item.className = 'new-image-item';
          item.innerHTML =
            '<img alt="">' +
            '<button type="button" class="new-image-remove" aria-label="Remove">&times;</button>' +
            '<span class="new-image-name"></span>';
          item.querySelector('img').src = URL.createObjectURL(file);
          item.querySelector('.new-image-name').textContent = file.name;
          item.querySelector('.new-image-remove').addEventListener('click', function () {
            const dt = new DataTransfer();
            Array.from(fileInput.files).forEach(function (f, i) {
              if (i !== idx) dt.items.add(f);
            });
            fileInput.files = dt.files;
            renderPreviews();
          });
          previewBox.appendChild(item);
        });
      };
      fileInput.addEventListener('change', renderPreviews);
    }
  };

  window.openAdminModal = function (url, title, onLoad) {
    const modalEl = document.getElementById('formModal');
    if (!modalEl || !window.bootstrap) return;
    const body = modalEl.querySelector('.modal-body');
    const titleEl = modalEl.querySelector('.modal-title');
    if (titleEl) titleEl.textContent = title || '';
    body.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-secondary" role="status"></div></div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
    fetch(url, { headers: { 'X-Requested-With': 'fetch' } })
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.text();
      })
      .then(function (html) {
        body.innerHTML = html;
        body.querySelectorAll('form.admin-form').forEach(function (form) {
          form.setAttribute('novalidate', 'novalidate');
        });
        if (typeof onLoad === 'function') onLoad();
      })
      .catch(function () {
        const msg = (window.ADMIN_I18N && window.ADMIN_I18N.loadError) || 'Could not load the form.';
        body.innerHTML = '<div class="alert alert-danger mb-0"></div>';
        body.firstElementChild.textContent = msg;
      });
  };

  window.openExhibitModal = function (url, title) {
    openAdminModal(url, title, initExhibitForm);
  };

  window.initRoomForm = function () {
    const form = document.querySelector('#formModal .admin-form');
    if (!form) return;
    setFormLang(document.documentElement.lang || 'en');
  };

  window.openRoomModal = function (url, title) {
    openAdminModal(url, title, initRoomForm);
  };

  let confirmCallback = null;

  window.confirmLogout = function (e) {
    e.preventDefault();
    const i18n = window.ADMIN_I18N || {};
    adminConfirm({
      title: i18n.logoutTitle || 'Log out',
      message: i18n.logoutMessage || 'Log out of the admin panel?',
      okLabel: i18n.logout || 'Log out',
      okVariant: 'danger',
      onConfirm: function () {
        const form = document.getElementById('logoutForm');
        if (form) form.submit();
      }
    });
    return false;
  };

  window.adminConfirm = function (options) {
    const modalEl = document.getElementById('confirmModal');
    if (!modalEl || !window.bootstrap) return;
    const extraWrap = modalEl.querySelector('#confirmExtraWrap');
    const extraCheck = modalEl.querySelector('#confirmExtraCheck');
    const extraLabel = extraWrap ? extraWrap.querySelector('label') : null;
    if (extraWrap && extraCheck && extraLabel) {
      const hasExtra = !!options.checkboxLabel;
      extraWrap.classList.toggle('d-none', !hasExtra);
      extraLabel.textContent = hasExtra ? options.checkboxLabel : '';
      extraCheck.checked = hasExtra && !!options.checkboxChecked;
    }
    confirmCallback = options.onConfirm
      ? function () {
          options.onConfirm(extraCheck ? extraCheck.checked : false);
        }
      : null;
    modalEl.querySelector('.modal-title').textContent = options.title || 'Please confirm';
    modalEl.querySelector('.confirm-message').textContent = options.message || 'Are you sure?';
    const ok = modalEl.querySelector('.confirm-ok');
    ok.textContent = options.okLabel || 'Confirm';
    ok.className = 'btn confirm-ok btn-' + (options.okVariant || 'danger');
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  };

  document.addEventListener('DOMContentLoaded', function () {
    const ok = document.querySelector('#confirmModal .confirm-ok');
    if (ok) {
      ok.addEventListener('click', function () {
        const cb = confirmCallback;
        confirmCallback = null;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmModal')).hide();
        if (typeof cb === 'function') cb();
      });
    }

    const flash = document.getElementById('flashData');
    if (flash && flash.dataset.message) {
      adminToast(flash.dataset.message, flash.dataset.variant || 'success');
    }
  });
})();
