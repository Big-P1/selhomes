/**
 * SELHOMES — public-site JavaScript. Progressive enhancement only: every
 * feature also works without JavaScript (links, :target menus, real forms).
 * No innerHTML with user data; text is set with textContent.
 * AI contribution declaration (supplied estimate; not independently verified): AI 15%, Human 85%.
 * AI-assisted sections, reasons and implications: Assisted with restructuring JavaScript for compatibility with server-rendered pages.
 * Human contribution (as reported): Original gallery, navigation, search and questionnaire interaction concepts.
 */
(function () {
  'use strict';
  document.documentElement.classList.remove('no-js');
  document.documentElement.classList.add('js');

  document.addEventListener('DOMContentLoaded', function () {
    initNavbar();
    initMobileMenu();
    initModals();
    initGallery();
    initAutoSubmit();
    initPhotoPreview();
  });

  /* Sticky navbar: transparent over the homepage hero, solid after scrolling. */
  function initNavbar() {
    var navbar = document.querySelector('.navbar[data-hero]');
    if (!navbar) return;
    var update = function () {
      var scrolled = window.scrollY > 40;
      navbar.classList.toggle('navbar-scrolled', scrolled);
      navbar.classList.toggle('navbar-transparent', !scrolled);
    };
    window.addEventListener('scroll', update, { passive: true });
    update();
  }

  /* Mobile drawer: opens via #mobile-menu link; JS adds aria-expanded, Escape and scroll lock. */
  function initMobileMenu() {
    var toggle = document.querySelector('.mobile-toggle');
    var menu = document.getElementById('mobile-menu');
    if (!toggle || !menu) return;
    var closeBtn = menu.querySelector('.mobile-menu-close');
    var open = function (e) {
      if (e) e.preventDefault();
      menu.classList.add('open');
      toggle.setAttribute('aria-expanded', 'true');
      document.body.style.overflow = 'hidden';
      if (closeBtn) closeBtn.focus();
    };
    var close = function (e) {
      if (e) e.preventDefault();
      menu.classList.remove('open');
      toggle.setAttribute('aria-expanded', 'false');
      document.body.style.overflow = '';
      toggle.focus();
    };
    toggle.addEventListener('click', open);
    if (closeBtn) closeBtn.addEventListener('click', close);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && menu.classList.contains('open')) close();
    });
  }

  /* Modals: links to #id open them; close button, backdrop click and Escape close them. */
  function initModals() {
    document.querySelectorAll('.modal-backdrop').forEach(function (modal) {
      var lastTrigger = null;
      var open = function () {
        modal.classList.add('open');
        document.body.style.overflow = 'hidden';
        var first = modal.querySelector('input:not([type=hidden]):not([tabindex="-1"]), textarea, button');
        if (first) first.focus();
      };
      var close = function () {
        modal.classList.remove('open');
        document.body.style.overflow = '';
        if (window.location.hash === '#' + modal.id) {
          history.replaceState(null, '', window.location.pathname + window.location.search);
        }
        if (lastTrigger) lastTrigger.focus();
      };
      document.querySelectorAll('a[href="#' + modal.id + '"]').forEach(function (trigger) {
        trigger.addEventListener('click', function (e) {
          e.preventDefault();
          lastTrigger = trigger;
          open();
        });
      });
      var closeBtn = modal.querySelector('.modal-close-btn');
      if (closeBtn) closeBtn.addEventListener('click', function (e) { e.preventDefault(); close(); });
      modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('open')) close();
      });
      if (modal.classList.contains('open') || window.location.hash === '#' + modal.id) {
        modal.classList.remove('open');
        open();
      }
    });
  }

  /* Gallery: thumbnails are links (?img=N) without JS; with JS they swap the main photo. */
  function initGallery() {
    var main = document.getElementById('detail-main-photo');
    var strip = document.getElementById('detail-thumbnails');
    if (!main || !strip) return;
    strip.querySelectorAll('.thumb-item').forEach(function (thumb) {
      thumb.addEventListener('click', function (e) {
        e.preventDefault();
        strip.querySelectorAll('.thumb-item').forEach(function (t) {
          t.classList.remove('active');
          t.removeAttribute('aria-current');
        });
        thumb.classList.add('active');
        thumb.setAttribute('aria-current', 'true');
        main.style.opacity = '0.4';
        window.setTimeout(function () {
          main.src = thumb.getAttribute('data-full');
          main.alt = thumb.getAttribute('data-alt') || '';
          main.style.opacity = '1';
        }, 150);
      });
    });
  }

  /* Catalogue: selects marked data-autosubmit submit their form on change. */
  function initAutoSubmit() {
    document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
      select.addEventListener('change', function () {
        if (select.form) select.form.submit();
      });
    });
  }

  /* Seller form: preview exactly the files in the file input (picked or dropped). */
  function initPhotoPreview() {
    var dropzone = document.getElementById('photo-dropzone');
    var input = document.getElementById('photo-file-input');
    var grid = document.getElementById('photo-preview-grid');
    var summary = document.getElementById('photo-preview-summary');
    if (!dropzone || !input || !grid) return;
    var MAX_FILES = 10;
    var MAX_BYTES = 3 * 1024 * 1024;
    var ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];

    var render = function () {
      grid.textContent = '';
      var files = Array.prototype.slice.call(input.files || []);
      var problems = [];
      files.forEach(function (file, i) {
        if (ALLOWED.indexOf(file.type) === -1) problems.push(file.name + ' is not a JPG, PNG or WebP photo.');
        else if (file.size > MAX_BYTES) problems.push(file.name + ' is larger than 3 MB.');
        if (i >= 12) return;
        var figure = document.createElement('figure');
        figure.className = 'preview-thumb-box';
        if (ALLOWED.indexOf(file.type) !== -1) {
          var img = document.createElement('img');
          img.alt = '';
          img.src = URL.createObjectURL(file);
          img.onload = function () { URL.revokeObjectURL(img.src); };
          figure.appendChild(img);
        }
        var caption = document.createElement('figcaption');
        caption.textContent = file.name;
        figure.appendChild(caption);
        grid.appendChild(figure);
      });
      if (files.length > MAX_FILES) problems.push('Choose at most ' + MAX_FILES + ' photos.');
      if (summary) {
        summary.textContent = files.length === 0
          ? 'No photos selected. Photos are optional and are only seen by SELHOMES staff.'
          : files.length + ' photo(s) selected — they upload when you press Submit Property.' + (problems.length ? ' Problem: ' + problems.join(' ') : '');
      }
    };

    input.addEventListener('change', render);
    ['dragenter', 'dragover'].forEach(function (type) {
      dropzone.addEventListener(type, function (e) { e.preventDefault(); dropzone.classList.add('dragover'); });
    });
    ['dragleave', 'drop'].forEach(function (type) {
      dropzone.addEventListener(type, function () { dropzone.classList.remove('dragover'); });
    });
    dropzone.addEventListener('drop', function (e) {
      e.preventDefault();
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
        // Put the dropped files into the real input so they are actually submitted.
        input.files = e.dataTransfer.files;
        render();
      }
    });
  }
})();
