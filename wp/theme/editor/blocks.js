/**
 * Smileawhile section blocks: editor UI generated from data/blocks.json (passed in as SW_BLOCKS).
 * The canvas shows the real section rendered by the server (animations off); the fields live in
 * the sidebar. Blocks are dynamic: save() returns null and only changed fields are stored.
 * Plain wp.element (no build step) so the theme ships as-is.
 */
(function (wp, cfg) {
  if (!wp || !cfg) return;
  var el = wp.element.createElement;
  var Fragment = wp.element.Fragment;
  var be = wp.blockEditor;
  var c = wp.components;
  var SSR = wp.serverSideRender;
  var useSelect = wp.data.useSelect;

  function counter(v, max) {
    var n = (v || '').length;
    return max ? n + ' / ' + max + ' characters' + (n > max * 0.9 ? ' (nearly full)' : '') : '';
  }
  function help(f, v) {
    return [f.help, counter(v, f.max)].filter(Boolean).join(' · ');
  }
  function clip(v, max) {
    return max ? String(v).slice(0, max) : String(v);
  }

  /* ---------- image field: current photo, replace from Media Library, reset ---------- */
  function ImageField(props) {
    var f = props.field, value = props.value || '', onChange = props.onChange;
    var mediaId = /^media:(\d+)$/.test(value) ? parseInt(value.slice(6), 10) : 0;
    var media = useSelect(function (select) {
      return mediaId ? select('core').getMedia(mediaId) : null;
    }, [mediaId]);
    var src = mediaId
      ? (media && (media.media_details && media.media_details.sizes && media.media_details.sizes.medium ? media.media_details.sizes.medium.source_url : media.source_url))
      : cfg.images[value];
    return el('div', { className: 'sw-image-field' },
      el('p', { className: 'sw-image-field__label' }, f.label + (f.ratio ? ' · shown ' + f.ratio : '')),
      src ? el('img', { src: src, alt: '', className: 'sw-image-field__thumb' })
          : el('div', { className: 'sw-image-field__empty' }, value ? 'Placeholder (no photo yet)' : 'No photo'),
      el(be.MediaUploadCheck, null,
        el(be.MediaUpload, {
          allowedTypes: ['image'],
          value: mediaId || undefined,
          onSelect: function (m) { onChange('media:' + m.id, m.alt || ''); },
          render: function (o) {
            return el(c.Button, { variant: 'secondary', onClick: o.open }, mediaId ? 'Replace photo' : 'Choose photo');
          },
        })),
      f.optional && value ? el(c.Button, { variant: 'link', isDestructive: true, onClick: function () { onChange('', ''); }, className: 'sw-image-field__reset' }, 'Remove photo') : null,
      props.isChanged && !(f.optional && !value) ? el(c.Button, { variant: 'link', isDestructive: true, onClick: props.onReset, className: 'sw-image-field__reset' }, 'Use original photo') : null,
      el('p', { className: 'components-base-control__help' },
        f.help || 'The website crops photos to fit. In the Media Library window, set "Focus point" on the photo to keep faces in view.')
    );
  }

  /* ---------- one field ---------- */
  function Field(props) {
    var f = props.field, v = props.value, set = props.onChange;
    switch (f.type) {
      case 'textarea':
        return el(c.TextareaControl, { label: f.label, value: v || '', help: help(f, v), rows: 3, onChange: function (x) { set(clip(x, f.max)); } });
      case 'select':
        return el(c.SelectControl, { label: f.label, value: v, options: cfg.options[f.options] || [], onChange: set });
      case 'tags':
        var s = Array.isArray(v) ? v.join(', ') : (v || '');
        return el(c.TextControl, {
          label: f.label, value: s, help: 'Separate with commas.',
          onChange: function (x) { set(x.split(',').map(function (t) { return t.replace(/^\s+/, '').slice(0, f.each || 20); }).slice(0, f.max)); },
        });
      case 'image':
        return el(ImageField, props);
      case 'checklist':
        var sel = Array.isArray(v) ? v : [];
        return el(c.BaseControl, { label: f.label, help: f.help, id: 'sw-' + f.key, __nextHasNoMarginBottom: true },
          (cfg.options[f.options] || []).map(function (o) {
            return el(c.CheckboxControl, {
              key: o.value, label: o.label, checked: sel.indexOf(o.value) !== -1, __nextHasNoMarginBottom: true,
              onChange: function (on) {
                var next = (cfg.options[f.options] || []).map(function (x) { return x.value; })
                  .filter(function (x) { return x === o.value ? on : sel.indexOf(x) !== -1; });
                set(next);
              },
            });
          }));
      default:
        return el(c.TextControl, { label: f.label, value: v || '', help: help(f, v), onChange: function (x) { set(clip(x, f.max)); } });
    }
  }

  /* ---------- repeatable items with fixed min/max ---------- */
  function Items(props) {
    var f = props.field, items = props.value || [], set = props.onChange, defaults = props.defaults || [];
    function update(i, key, val, alt) {
      var next = items.map(function (it) { return Object.assign({}, it); });
      next[i][key] = val;
      if (alt !== undefined) {
        var img = f.fields.filter(function (x) { return x.key === key && x.alt; })[0];
        if (img) next[i][img.alt] = alt;
      }
      set(next);
    }
    function move(i, d) {
      var next = items.slice(); var t = next[i]; next[i] = next[i + d]; next[i + d] = t; set(next);
    }
    function remove(i) { set(items.filter(function (_, j) { return j !== i; })); }
    function add() {
      var blank = {};
      f.fields.forEach(function (x) { blank[x.key] = x.type === 'tags' ? [] : (x.type === 'select' ? ((cfg.options[x.options] || [])[0] || {}).value : ''); });
      set(items.concat([Object.assign({}, defaults[items.length] || {}, blank)]));
    }
    return el(Fragment, null,
      f.help ? el('p', { className: 'components-base-control__help sw-items-help' }, f.help) : null,
      items.map(function (it, i) {
        return el(c.PanelBody, { key: i, title: (i + 1) + '. ' + (it[f.itemLabel] || 'New item'), initialOpen: false, className: 'sw-item' },
          f.fields.map(function (sf) {
            return el(Field, {
              key: sf.key, field: sf, value: it[sf.key],
              isChanged: sf.type === 'image' && defaults[i] && it[sf.key] !== defaults[i][sf.key],
              onReset: function () { update(i, sf.key, defaults[i] ? defaults[i][sf.key] : '', defaults[i] && sf.alt ? defaults[i][sf.alt] : undefined); },
              onChange: function (val, alt) { update(i, sf.key, val, alt); },
            });
          }),
          el('div', { className: 'sw-item__tools' },
            el(c.Button, { size: 'small', variant: 'tertiary', disabled: i === 0, onClick: function () { move(i, -1); } }, 'Move up'),
            el(c.Button, { size: 'small', variant: 'tertiary', disabled: i === items.length - 1, onClick: function () { move(i, 1); } }, 'Move down'),
            f.min < f.max ? el(c.Button, { size: 'small', variant: 'tertiary', isDestructive: true, disabled: items.length <= f.min, onClick: function () { remove(i); } }, 'Remove') : null
          ));
      }),
      f.min < f.max ? el(c.Button, { variant: 'secondary', disabled: items.length >= f.max, onClick: add, className: 'sw-items-add' },
        items.length >= f.max ? 'Maximum ' + f.max + ' reached' : 'Add item') : null
    );
  }

  /* ---------- register every block ---------- */
  cfg.blocks.forEach(function (b) {
    var defaults = cfg.defaults[b.name] || {};
    var attributes = {};
    b.fields.forEach(function (f) {
      attributes[f.key] = { type: f.type === 'items' || f.type === 'tags' || f.type === 'checklist' ? 'array' : 'string' };
      if (f.alt) attributes[f.alt] = { type: 'string' };
    });

    wp.blocks.registerBlockType('smileawhile/' + b.name, {
      apiVersion: 3,
      title: b.title,
      description: b.description || 'Section of the Smileawhile website. Edit the text and photos in the sidebar.',
      icon: b.icon,
      category: 'smileawhile',
      attributes: attributes,
      supports: { html: false, customClassName: false, className: false, reusable: false },
      edit: function (props) {
        var a = props.attributes;
        var val = function (k) { return a[k] !== undefined ? a[k] : defaults[k]; };
        var changed = b.fields.some(function (f) { return a[f.key] !== undefined; });
        var blockProps = be.useBlockProps({ className: 'sw-block' });

        var fields = [], lists = [];
        b.fields.forEach(function (f) {
          if (f.type === 'items') {
            lists.push(el(c.PanelBody, { key: f.key, title: f.label, initialOpen: false },
              el(Items, { field: f, value: val(f.key), defaults: defaults[f.key], onChange: function (v) { var o = {}; o[f.key] = v; props.setAttributes(o); } })));
            return;
          }
          fields.push(el(Field, {
            key: f.key, field: f, value: val(f.key),
            isChanged: f.type === 'image' && a[f.key] !== undefined,
            onReset: function () { var o = {}; o[f.key] = undefined; if (f.alt) o[f.alt] = undefined; props.setAttributes(o); },
            onChange: function (v, alt) {
              var o = {}; o[f.key] = v;
              if (f.alt && alt !== undefined) o[f.alt] = alt;
              props.setAttributes(o);
            },
          }));
          if (f.type === 'image' && f.alt) {
            fields.push(el(c.TextControl, {
              key: f.alt, label: 'Photo description (for screen readers)', value: val(f.alt) || '',
              help: 'Describe what is in the photo.',
              onChange: function (x) { var o = {}; o[f.alt] = x.slice(0, 160); props.setAttributes(o); },
            }));
          }
        });

        return el('div', blockProps,
          el(be.InspectorControls, null,
            fields.length ? el(c.PanelBody, { title: 'Text & photos', initialOpen: true }, fields) : null,
            lists,
            changed ? el(c.PanelBody, { title: 'Reset', initialOpen: false },
              el('p', null, 'Put this section back to the original text and photos.'),
              el(c.Button, {
                variant: 'secondary', isDestructive: true,
                onClick: function () {
                  var o = {}; Object.keys(attributes).forEach(function (k) { o[k] = undefined; });
                  props.setAttributes(o);
                },
              }, 'Reset section')) : null
          ),
          b.inner ? el('section', { className: 'section legal' },
            el('div', { className: 'container legal__grid' },
              val('notice') ? el('aside', { className: 'legal__notice' }, el('strong', null, 'Sample text. '), val('notice')) : null,
              el('div', { className: 'prose legal__prose' },
                val('updated') ? el('p', { className: 'legal__updated' }, val('updated')) : null,
                el(be.InnerBlocks, { allowedBlocks: ['core/heading', 'core/paragraph', 'core/list', 'core/list-item'], templateLock: false }))))
          : el('div', { className: 'sw-block-preview' },
            el(SSR, {
              block: 'smileawhile/' + b.name,
              attributes: a,
              httpMethod: 'POST',
              LoadingResponsePlaceholder: function (p) { return el('div', { className: 'sw-block-loading' }, p.children); },
            }))
        );
      },
      save: function () { return b.inner ? el(be.InnerBlocks.Content) : null; },
    });
  });
})(window.wp, window.SW_BLOCKS);
