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
            text(__('Tag slug', 'padangkita-microsite-tags'), a.tagSlug, set('tagSlug'),
              __('Source tag for this section.', 'padangkita-microsite-tags')),
            text(__('Subtag slug', 'padangkita-microsite-tags'), a.subtagSlug, set('subtagSlug'),
              __('Optional second tag both articles must carry.', 'padangkita-microsite-tags')),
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
              ? text(__('Post IDs', 'padangkita-microsite-tags'), a.manualIds, set('manualIds'),
                  __('Comma separated post IDs in display order.', 'padangkita-microsite-tags'))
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
            }, __('Comma separated TradingView symbols. Empty uses the plugin setting.', 'padangkita-microsite-tags'))
          )
        ),
        preview('padangkita/microsite-ticker', a)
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
              help: __('Empty uses the plugin setting.', 'padangkita-microsite-tags'),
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
