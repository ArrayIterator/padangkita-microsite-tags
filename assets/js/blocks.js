(function () {
  'use strict';

  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var InspectorControls = wp.blockEditor.InspectorControls;
  var PanelBody = wp.components.PanelBody;
  var TextControl = wp.components.TextControl;
  var TextareaControl = wp.components.TextareaControl;
  var SelectControl = wp.components.SelectControl;
  var ToggleControl = wp.components.ToggleControl;
  var RangeControl = wp.components.RangeControl;
  var ServerSideRender = wp.serverSideRender;
  var __ = wp.i18n.__;
  var useRef = wp.element.useRef;
  var useEffect = wp.element.useEffect;

  function AjaxSelect(props) {
    var ref = useRef(null);
    useEffect(function () {
      var $ = window.jQuery;
      if (!$ || !ref.current || !window.pkmtSearch) {
        return undefined;
      }
      var select = $(ref.current);
      select.select2({
        width: '100%',
        placeholder: props.placeholder,
        allowClear: !!props.allowClear,
        minimumInputLength: 2,
        ajax: {
          url: window.pkmtSearch.restUrl,
          dataType: 'json',
          delay: 250,
          cache: true,
          headers: { 'X-WP-Nonce': window.pkmtSearch.nonce },
          data: function (params) {
            return { type: props.type, value: props.valueType, q: params.term || '' };
          },
          processResults: function (data) {
            return { results: (data.results || []).slice(0, 20) };
          }
        }
      });
      select.on('change.pkmt', function () {
        var value = select.val();
        props.onChange(Array.isArray(value) ? value.join(',') : (value || ''));
      });
      return function () {
        select.off('change.pkmt');
        if (select.data('select2')) {
          select.select2('destroy');
        }
      };
    }, []);
    var values = props.multiple
      ? String(props.value || '').split(',').filter(Boolean)
      : (props.value ? [props.value] : []);
    return el('div', { className: 'components-base-control pkmt-ajax-select' },
      el('label', { className: 'components-base-control__label' }, props.label),
      el('select', {
        ref: ref,
        multiple: !!props.multiple,
        defaultValue: props.multiple ? values : (values[0] || '')
      },
        props.allowClear ? el('option', { value: '' }, '') : null,
        values.map(function (value) {
          return el('option', { key: value, value: value }, value);
        })
      ),
      props.help ? el('p', { className: 'components-base-control__help' }, props.help) : null
    );
  }

  function preview(name, attributes) {
    return el(ServerSideRender, { block: name, attributes: attributes });
  }

  function text(label, value, onChange, help) {
    return el(TextControl, {
      label: label,
      value: value || '',
      help: help || undefined,
      onChange: onChange
    });
  }

  wp.blocks.registerBlockType('padangkita/microsite-hero', {
    title: __('Microsite Hero', 'padangkita-microsite-tags'),
    icon: 'layout',
    category: 'theme',
    edit: function (props) {
      var a = props.attributes;
      var set = function (key) {
        return function (value) {
          var next = {};
          next[key] = value;
          props.setAttributes(next);
        };
      };
      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Hero', 'padangkita-microsite-tags'), initialOpen: true },
            text(__('Eyebrow', 'padangkita-microsite-tags'), a.eyebrow, set('eyebrow')),
            text(__('Title', 'padangkita-microsite-tags'), a.title, set('title')),
            el(TextareaControl, {
              label: __('Description', 'padangkita-microsite-tags'),
              value: a.description || '',
              onChange: set('description')
            }),
            text(__('Background image URL', 'padangkita-microsite-tags'), a.backgroundImage, set('backgroundImage')),
            text(__('Logo URL', 'padangkita-microsite-tags'), a.logoUrl, set('logoUrl')),
            el(SelectControl, {
              label: __('Accent', 'padangkita-microsite-tags'),
              value: a.accent,
              options: [
                { label: 'Primary', value: 'primary' },
                { label: 'Secondary', value: 'secondary' },
                { label: 'Accent', value: 'accent' }
              ],
              onChange: set('accent')
            })
          )
        ),
        preview('padangkita/microsite-hero', a)
      );
    },
    save: function () { return null; }
  });

  wp.blocks.registerBlockType('padangkita/microsite-article-list', {
    title: __('Microsite Article List', 'padangkita-microsite-tags'),
    icon: 'list-view',
    category: 'theme',
    edit: function (props) {
      var a = props.attributes;
      var set = function (key) {
        return function (value) {
          var next = {};
          next[key] = value;
          props.setAttributes(next);
        };
      };
      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Articles', 'padangkita-microsite-tags'), initialOpen: true },
            text(__('Heading', 'padangkita-microsite-tags'), a.heading, set('heading')),
            el(AjaxSelect, {
              label: __('Tag', 'padangkita-microsite-tags'),
              placeholder: __('Search tags', 'padangkita-microsite-tags'),
              type: 'tag', valueType: 'slug', value: a.tagSlug,
              help: __('Source tag for this section.', 'padangkita-microsite-tags'),
              onChange: set('tagSlug')
            }),
            el(AjaxSelect, {
              label: __('Subtag', 'padangkita-microsite-tags'),
              placeholder: __('Search subtags', 'padangkita-microsite-tags'),
              type: 'tag', valueType: 'slug', value: a.subtagSlug, allowClear: true,
              help: __('Optional second tag both articles must carry.', 'padangkita-microsite-tags'),
              onChange: set('subtagSlug')
            }),
            el(SelectControl, {
              label: __('Layout', 'padangkita-microsite-tags'),
              value: a.layout,
              options: [
                { label: __('Lead + grid', 'padangkita-microsite-tags'), value: 'lead-grid' },
                { label: __('Grid', 'padangkita-microsite-tags'), value: 'grid' },
                { label: __('List with thumbnails', 'padangkita-microsite-tags'), value: 'list-thumb' },
                { label: __('Text list', 'padangkita-microsite-tags'), value: 'list-text' },
                { label: __('Sidebar latest', 'padangkita-microsite-tags'), value: 'sidebar' }
              ],
              onChange: set('layout')
            }),
            el(RangeControl, {
              label: __('Article count', 'padangkita-microsite-tags'),
              value: a.count,
              min: 1,
              max: 24,
              onChange: set('count')
            }),
            el(SelectControl, {
              label: __('Order', 'padangkita-microsite-tags'),
              value: a.order,
              options: [
                { label: __('Latest', 'padangkita-microsite-tags'), value: 'latest' },
                { label: __('Hot and Featured first', 'padangkita-microsite-tags'), value: 'hot' },
                { label: __('Manual post IDs', 'padangkita-microsite-tags'), value: 'manual' }
              ],
              onChange: set('order')
            }),
            a.order === 'manual'
              ? el(AjaxSelect, {
                  label: __('Manual articles', 'padangkita-microsite-tags'),
                  placeholder: __('Search articles', 'padangkita-microsite-tags'),
                  type: 'post', valueType: 'id', value: a.manualIds, multiple: true,
                  help: __('Search and pick up to 24 articles.', 'padangkita-microsite-tags'),
                  onChange: set('manualIds')
                })
              : null,
            el(SelectControl, {
              label: __('Pagination', 'padangkita-microsite-tags'),
              value: a.pagination,
              options: [
                { label: __('None', 'padangkita-microsite-tags'), value: 'none' },
                { label: __('Load more', 'padangkita-microsite-tags'), value: 'load-more' },
                { label: __('Page links', 'padangkita-microsite-tags'), value: 'pagination' }
              ],
              onChange: set('pagination')
            }),
            text(__('Section ID', 'padangkita-microsite-tags'), a.uid, set('uid'),
              __('Unique within the template. Used by page links.', 'padangkita-microsite-tags'))
          ),
          el(PanelBody, { title: __('Card fields', 'padangkita-microsite-tags'), initialOpen: false },
            el(ToggleControl, { label: __('Image', 'padangkita-microsite-tags'), checked: !!a.showImage, onChange: set('showImage') }),
            el(ToggleControl, { label: __('Excerpt', 'padangkita-microsite-tags'), checked: !!a.showExcerpt, onChange: set('showExcerpt') }),
            el(ToggleControl, { label: __('Date', 'padangkita-microsite-tags'), checked: !!a.showDate, onChange: set('showDate') }),
            el(ToggleControl, { label: __('Author', 'padangkita-microsite-tags'), checked: !!a.showAuthor, onChange: set('showAuthor') })
          )
        ),
        preview('padangkita/microsite-article-list', a)
      );
    },
    save: function () { return null; }
  });

  wp.blocks.registerBlockType('padangkita/microsite-ticker', {
    title: __('Microsite Ticker', 'padangkita-microsite-tags'),
    icon: 'chart-line',
    category: 'theme',
    edit: function (props) {
      var a = props.attributes;
      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Ticker', 'padangkita-microsite-tags'), initialOpen: true },
            text(__('Symbols', 'padangkita-microsite-tags'), a.symbols, function (value) {
              props.setAttributes({ symbols: value });
            }, __('Comma separated TradingView symbols. Empty uses the block default.', 'padangkita-microsite-tags'))
          )
        ),
        preview('padangkita/microsite-ticker', a)
      );
    },
    save: function () { return null; }
  });


  wp.blocks.registerBlockType('padangkita/microsite-livescore', {
    title: __('Microsite Livescore', 'padangkita-microsite-tags'),
    icon: 'awards',
    category: 'theme',
    supports: { multiple: false },
    edit: function (props) {
      var a = props.attributes;
      var set = function (key) {
        return function (value) {
          var next = {};
          next[key] = value;
          props.setAttributes(next);
        };
      };
      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Livescore', 'padangkita-microsite-tags'), initialOpen: true },
            text(__('Title', 'padangkita-microsite-tags'), a.title, set('title'),
              __('Empty uses the league name.', 'padangkita-microsite-tags')),
            el(AjaxSelect, {
              label: __('League', 'padangkita-microsite-tags'),
              placeholder: __('Search leagues', 'padangkita-microsite-tags'),
              type: 'league', valueType: 'slug', value: a.leagueSlug,
              help: __('Published templates and admin preview sync the selected league.', 'padangkita-microsite-tags'),
              onChange: set('leagueSlug')
            }),
            el(SelectControl, {
              label: __('Mode', 'padangkita-microsite-tags'),
              value: a.mode,
              options: [
                { label: __('Live', 'padangkita-microsite-tags'), value: 'live' },
                { label: __('Today', 'padangkita-microsite-tags'), value: 'today' },
                { label: __('Upcoming', 'padangkita-microsite-tags'), value: 'upcoming' },
                { label: __('Results', 'padangkita-microsite-tags'), value: 'results' }
              ],
              onChange: set('mode')
            }),
            el(RangeControl, {
              label: __('Match count', 'padangkita-microsite-tags'),
              value: a.limit,
              min: 1,
              max: 24,
              onChange: set('limit')
            }),
            el(RangeControl, {
              label: __('Refresh seconds', 'padangkita-microsite-tags'),
              value: a.refreshInterval,
              min: 30,
              max: 300,
              step: 15,
              onChange: set('refreshInterval')
            }),
            el(ToggleControl, {
              label: __('Team logos', 'padangkita-microsite-tags'),
              checked: !!a.showLogo,
              onChange: set('showLogo')
            })
          )
        ),
        preview('padangkita/microsite-livescore', a)
      );
    },
    save: function () { return null; }
  });

  wp.blocks.registerBlockType('padangkita/microsite-disclaimer', {
    title: __('Microsite Disclaimer', 'padangkita-microsite-tags'),
    icon: 'info',
    category: 'theme',
    edit: function (props) {
      var a = props.attributes;
      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Disclaimer', 'padangkita-microsite-tags'), initialOpen: true },
            el(TextareaControl, {
              label: __('Text', 'padangkita-microsite-tags'),
              value: a.text || '',
              help: __('Empty uses the block default.', 'padangkita-microsite-tags'),
              onChange: function (value) { props.setAttributes({ text: value }); }
            })
          )
        ),
        preview('padangkita/microsite-disclaimer', a)
      );
    },
    save: function () { return null; }
  });
})();
