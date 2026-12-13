(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'interactive' || document.readyState === 'complete') {
      queueMicrotask(fn);
    } else {
      document.addEventListener('DOMContentLoaded', fn, { once: true });
    }
  }

  function hasMarketingConsent() {
    return document.cookie.split(';').some(function (part) {
      return part.trim() === 'cmplz_marketing=allow';
    });
  }

  function loadTicker(box) {
    if (!box || box.dataset.pkmtLoaded === '1') {
      return;
    }
    box.dataset.pkmtLoaded = '1';
    var config;
    try {
      config = JSON.parse(box.dataset.config || '{}');
    } catch (error) {
      return;
    }
    var dark = document.documentElement.getAttribute('data-color-scheme') === 'dark';
    config.colorTheme = dark ? 'dark' : 'light';
    box.innerHTML = '';
    var widget = document.createElement('div');
    widget.className = 'tradingview-widget-container__widget';
    box.appendChild(widget);
    var script = document.createElement('script');
    script.src = 'https://s3.tradingview.com/external-embedding/embed-widget-ticker-tape.js';
    script.async = true;
    script.textContent = JSON.stringify(config);
    box.appendChild(script);
  }

  function initTickers() {
    document.querySelectorAll('[data-pkmt-ticker]').forEach(function (box) {
      var button = box.querySelector('[data-pkmt-ticker-load]');
      if (button) {
        button.addEventListener('click', function () { loadTicker(box); });
      }
      if (hasMarketingConsent()) {
        loadTicker(box);
      }
    });
  }

  function initLoadMore() {
    document.querySelectorAll('[data-pkmt-load-more]').forEach(function (button) {
      button.addEventListener('click', function () {
        var section = button.closest('[data-pkmt-list]');
        var items = section ? section.querySelector('[data-pkmt-items]') : null;
        if (!items || !window.pkmtData) {
          return;
        }
        var ids = Array.prototype.map.call(
          document.querySelectorAll('[data-pkmt-post-id]'),
          function (card) { return card.dataset.pkmtPostId; }
        );
        var url = new URL(window.pkmtData.restUrl, window.location.origin);
        url.searchParams.set('attrs', button.dataset.attrs || '{}');
        url.searchParams.set('offset', '0');
        url.searchParams.set('exclude', ids.slice(0, 200).join(','));
        button.disabled = true;
        fetch(url.toString(), { credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (data) {
            if (data.html) {
              items.insertAdjacentHTML('beforeend', data.html);
            }
            if (!data.hasMore || !data.html) {
              button.remove();
            } else {
              button.disabled = false;
            }
          })
          .catch(function () {
            button.disabled = false;
          });
      });
    });
  }

  function initDrawer() {
    var drawer = document.querySelector('[data-pkmt-drawer]');
    var backdrop = document.querySelector('.pkmt-drawer-backdrop');
    if (!drawer) {
      return;
    }
    function setOpen(open) {
      drawer.hidden = !open;
      if (backdrop) {
        backdrop.hidden = !open;
      }
      document.body.style.overflow = open ? 'hidden' : '';
    }
    document.querySelectorAll('[data-pkmt-drawer-open]').forEach(function (button) {
      button.addEventListener('click', function () { setOpen(true); });
    });
    document.querySelectorAll('[data-pkmt-drawer-close]').forEach(function (button) {
      button.addEventListener('click', function () { setOpen(false); });
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        setOpen(false);
      }
    });
  }

  ready(function () {
    initTickers();
    initLoadMore();
    initDrawer();
  });
})();
