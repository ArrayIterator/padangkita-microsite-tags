(function () {
  'use strict';

  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var useState = wp.element.useState;
  var BlockEditorProvider = wp.blockEditor.BlockEditorProvider;
  var BlockTools = wp.blockEditor.BlockTools;
  var WritingFlow = wp.blockEditor.WritingFlow;
  var ObserveTyping = wp.blockEditor.ObserveTyping;
  var BlockList = wp.blockEditor.BlockList;
  var BlockInspector = wp.blockEditor.BlockInspector;
  var Inserter = wp.blockEditor.Inserter;
  var Button = wp.components.Button;
  var PanelBody = wp.components.PanelBody;
  var SelectControl = wp.components.SelectControl;
  var TextControl = wp.components.TextControl;
  var Notice = wp.components.Notice;
  var __ = wp.i18n.__;
  var data = window.pkmtBuilder || {};
  var template = data.template || {};

  if (wp.blockLibrary && wp.blockLibrary.registerCoreBlocks) {
    wp.blockLibrary.registerCoreBlocks();
  }
  if (wp.apiFetch && wp.apiFetch.use && wp.apiFetch.createNonceMiddleware) {
    wp.apiFetch.use(wp.apiFetch.createNonceMiddleware(data.restNonce || ''));
  }

  function request(path, options) {
    var config = options || {};
    config.path = path;
    config.headers = { 'X-WP-Nonce': data.restNonce || '' };
    return wp.apiFetch(config);
  }

  function modeOptions() {
    return [
      { label: __('Use theme default', 'padangkita-microsite-tags'), value: 'default' },
      { label: __('Custom microsite', 'padangkita-microsite-tags'), value: 'custom' },
      { label: __('Disable', 'padangkita-microsite-tags'), value: 'disabled' }
    ];
  }

  function App() {
    var parsed = wp.blocks.parse(template.blocks || '');
    var blocksState = useState(parsed);
    var blocks = blocksState[0];
    var setBlocks = blocksState[1];
    var nameState = useState(template.name || '');
    var name = nameState[0];
    var setName = nameState[1];
    var settingsState = useState(template.settings || {});
    var settings = settingsState[0];
    var setSettings = settingsState[1];
    var statusState = useState(template.status || 'draft');
    var status = statusState[0];
    var setStatus = statusState[1];
    var busyState = useState(false);
    var busy = busyState[0];
    var setBusy = busyState[1];
    var noticeState = useState(null);
    var notice = noticeState[0];
    var setNotice = noticeState[1];
    var deviceState = useState('desktop');
    var device = deviceState[0];
    var setDevice = deviceState[1];
    var schemeState = useState('light');
    var scheme = schemeState[0];
    var setScheme = schemeState[1];

    function setSetting(key, value) {
      var next = Object.assign({}, settings);
      next[key] = value;
      setSettings(next);
    }

    function applyTemplate(next) {
      if (!next) {
        return;
      }
      setName(next.name || '');
      setSettings(next.settings || {});
      setStatus(next.status || 'draft');
      setBlocks(wp.blocks.parse(next.blocks || ''));
    }

    function save() {
      setBusy(true);
      setNotice(null);
      return request('/pkmt/v1/templates/' + template.id, {
        method: 'POST',
        data: {
          name: name,
          tag_id: template.tag_id,
          target_type: template.target_type || 'tag',
          target_id: template.target_id || template.tag_id,
          blocks: wp.blocks.serialize(blocks),
          settings: settings
        }
      }).then(function (next) {
        applyTemplate(next);
        setNotice({ status: 'success', text: __('Draft saved. Visitors still see the theme archive until this template is published.', 'padangkita-microsite-tags') });
        return next;
      }).catch(function () {
        setNotice({ status: 'error', text: __('Save failed safely. Nothing was published.', 'padangkita-microsite-tags') });
        return null;
      }).finally(function () {
        setBusy(false);
      });
    }

    function preview() {
      save().then(function (saved) {
        if (saved && data.previewUrl) {
          window.open(data.previewUrl, '_blank', 'noopener');
        }
      });
    }

    function action(name) {
      setBusy(true);
      setNotice(null);
      request('/pkmt/v1/templates/' + template.id + '/' + name, { method: 'POST' })
        .then(function (next) {
          applyTemplate(next);
          setNotice({ status: 'success', text: __('Done.', 'padangkita-microsite-tags') });
        })
        .catch(function () {
          setNotice({ status: 'error', text: __('Action failed safely. The theme archive keeps serving visitors.', 'padangkita-microsite-tags') });
        })
        .finally(function () { setBusy(false); });
    }

    var widths = { desktop: '1360px', tablet: '768px', mobile: '390px' };
    var menuOptions = [{ label: __('No menu', 'padangkita-microsite-tags'), value: '0' }]
      .concat((data.menus || []).map(function (menu) {
        return { label: menu.name, value: String(menu.id) };
      }));

    return el('div', { className: 'pkmt-builder' },
      el('div', { className: 'pkmt-builder__bar' },
        el('a', { className: 'button', href: data.listUrl }, __('Templates', 'padangkita-microsite-tags')),
        el('input', {
          className: 'pkmt-builder__name',
          value: name,
          'aria-label': __('Template name', 'padangkita-microsite-tags'),
          onChange: function (event) { setName(event.target.value); }
        }),
        el('span', { className: 'pkmt-builder__status' }, status),
        el('span', { className: 'pkmt-builder__spacer' }),
        ['desktop', 'tablet', 'mobile'].map(function (item) {
          return el(Button, {
            key: item,
            variant: device === item ? 'primary' : 'secondary',
            onClick: function () { setDevice(item); }
          }, item);
        }),
        el(Button, {
          variant: 'secondary',
          onClick: function () { setScheme(scheme === 'dark' ? 'light' : 'dark'); }
        }, scheme === 'dark' ? __('Light', 'padangkita-microsite-tags') : __('Dark', 'padangkita-microsite-tags')),
        el(Button, { variant: 'secondary', disabled: busy, onClick: preview },
          __('Preview', 'padangkita-microsite-tags')),
        el(Button, { variant: 'secondary', disabled: busy, onClick: save },
          __('Save draft', 'padangkita-microsite-tags')),
        status === 'published'
          ? el(Button, { variant: 'secondary', disabled: busy, onClick: function () { action('unpublish'); } },
              __('Unpublish', 'padangkita-microsite-tags'))
          : el(Button, { variant: 'primary', disabled: busy, onClick: function () { action('publish'); } },
              __('Publish', 'padangkita-microsite-tags')),
        el(Button, { variant: 'tertiary', disabled: busy, onClick: function () { action('rollback'); } },
          __('Rollback', 'padangkita-microsite-tags'))
      ),
      notice ? el(Notice, {
        status: notice.status,
        isDismissible: true,
        onRemove: function () { setNotice(null); }
      }, notice.text) : null,
      el(BlockEditorProvider, {
        value: blocks,
        onInput: setBlocks,
        onChange: setBlocks,
        settings: { allowedBlockTypes: data.allowedBlocks || true }
      },
        el('div', { className: 'pkmt-builder__main' },
          el('div', { className: 'pkmt-builder__canvas-wrap' },
            el('div', { className: 'pkmt-builder__tools' },
              el(Inserter, {
                rootClientId: null,
                position: 'bottom right',
                renderToggle: function (props) {
                  return el(Button, {
                    variant: 'primary',
                    onClick: props.onToggle,
                    'aria-haspopup': 'true',
                    'aria-expanded': props.isOpen
                  }, __('Add block', 'padangkita-microsite-tags'));
                }
              })
            ),
            el('div', {
              className: 'editor-styles-wrapper pkmt-builder__canvas pkmt-builder__canvas--' + scheme,
              style: { maxWidth: widths[device] }
            },
              el(BlockTools, null,
                el(WritingFlow, null,
                  el(ObserveTyping, null,
                    el(BlockList, { className: 'is-root-container' })
                  )
                )
              )
            )
          ),
          el('aside', { className: 'pkmt-builder__sidebar' },
            el(BlockInspector, null),
            el(PanelBody, { title: __('Microsite display', 'padangkita-microsite-tags'), initialOpen: true },
              el(SelectControl, {
                label: __('Header', 'padangkita-microsite-tags'),
                value: settings.header_mode || 'default',
                options: modeOptions(),
                onChange: function (value) { setSetting('header_mode', value); }
              }),
              el(SelectControl, {
                label: __('Footer', 'padangkita-microsite-tags'),
                value: settings.footer_mode || 'default',
                options: modeOptions(),
                onChange: function (value) { setSetting('footer_mode', value); }
              }),
              el(SelectControl, {
                label: __('Mobile drawer', 'padangkita-microsite-tags'),
                value: settings.drawer_mode || 'default',
                options: modeOptions(),
                onChange: function (value) { setSetting('drawer_mode', value); }
              }),
              el(SelectControl, {
                label: __('Color scheme', 'padangkita-microsite-tags'),
                value: settings.color_scheme || 'default',
                options: [
                  { label: __('Theme default', 'padangkita-microsite-tags'), value: 'default' },
                  { label: __('Light', 'padangkita-microsite-tags'), value: 'light' },
                  { label: __('Dark', 'padangkita-microsite-tags'), value: 'dark' },
                  { label: __('Custom background', 'padangkita-microsite-tags'), value: 'custom' }
                ],
                onChange: function (value) { setSetting('color_scheme', value); }
              }),
              el(TextControl, {
                label: __('Custom background', 'padangkita-microsite-tags'),
                type: 'color',
                value: settings.background || '#ffffff',
                onChange: function (value) { setSetting('background', value); }
              }),
              el(TextControl, {
                label: __('Accent color', 'padangkita-microsite-tags'),
                type: 'color',
                value: settings.accent || '#052962',
                onChange: function (value) { setSetting('accent', value); }
              }),
              el(TextControl, {
                label: __('Microsite logo URL', 'padangkita-microsite-tags'),
                type: 'url',
                value: settings.logo_url || '',
                onChange: function (value) { setSetting('logo_url', value); }
              }),
              el(SelectControl, {
                label: __('Microsite menu', 'padangkita-microsite-tags'),
                value: String(settings.menu_id || 0),
                options: menuOptions,
                onChange: function (value) { setSetting('menu_id', parseInt(value, 10) || 0); }
              }),
              el(TextControl, {
                label: __('Footer tagline', 'padangkita-microsite-tags'),
                value: settings.footer_tagline || '',
                onChange: function (value) { setSetting('footer_tagline', value); }
              })
            )
          )
        )
      )
    );
  }

  function mount() {
    var root = document.getElementById('pkmt-builder-root');
    if (!root) {
      return;
    }
    if (wp.element.createRoot) {
      wp.element.createRoot(root).render(el(App));
    } else {
      wp.element.render(el(App), root);
    }
  }

  if (document.readyState === 'interactive' || document.readyState === 'complete') {
    queueMicrotask(mount);
  } else {
    document.addEventListener('DOMContentLoaded', mount, { once: true });
  }
})();
