(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'interactive' || document.readyState === 'complete') {
      queueMicrotask(fn);
    } else {
      document.addEventListener('DOMContentLoaded', fn, { once: true });
    }
  }

  ready(function () {
    if (!window.jQuery || !window.pkmtAdminSearch) {
      return;
    }
    var $ = window.jQuery;
    $('.pkmt-tag-select').each(function () {
      var select = $(this);
      var form = select.closest('form');
      var typeSelect = form.find('.pkmt-target-type');
      function targetType() {
        return typeSelect.val() === 'page' ? 'page' : 'tag';
      }
      select.select2({
        width: '100%',
        placeholder: window.pkmtAdminSearch.placeholder,
        minimumInputLength: 2,
        ajax: {
          url: window.pkmtAdminSearch.restUrl,
          dataType: 'json',
          delay: 250,
          cache: true,
          headers: { 'X-WP-Nonce': window.pkmtAdminSearch.nonce },
          data: function (params) {
            return { type: targetType(), value: 'id', q: params.term || '' };
          },
          processResults: function (data) {
            return { results: (data.results || []).slice(0, 20) };
          }
        }
      });
      typeSelect.on('change', function () {
        select.val(null).trigger('change');
        select.attr(
          'data-placeholder',
          targetType() === 'page'
            ? window.pkmtAdminSearch.pagePlaceholder
            : window.pkmtAdminSearch.placeholder
        );
      });
    });
  });
})();
