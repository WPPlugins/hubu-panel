/**
 * Field: custom_fonts
 *
 * Row ordering, cloning and removal are the repeater's — this field renders
 * the repeater DOM contract, so the work here is only to hand the element to
 * `$.fn.upf_field_repeater` and then add the two things a font list needs on
 * top: a preview of each face as it will actually render, and a datalist so a
 * second cut of a typeface is spelled exactly like the first.
 *
 * The field ships its own behaviour rather than joining assets/js/main.js
 * because the panel loads main.min.js in every normal install, so a change
 * there would need the minified bundle rebuilt to take effect.
 *
 * The rendered markup already carries the saved values and submits whatever it
 * printed, so a failure to load this file costs the preview and the drag —
 * never the data.
 */
(function ($) {
  'use strict';

  var SELECTOR = '.upf-field-custom_fonts';
  var previewSeq = 0;
  var $previewStyle = null;
  var previewRules = {};

  // Localised by the field's enqueue(); the fallback keeps the preview
  // working if the script is ever loaded on its own.
  var i18n = $.extend(
    {
      unnamed: 'Untitled font',
      pick: 'Choose a font file to preview it.',
      unsupported: 'That file is not a font this browser can load.'
    },
    (window.upfCustomFonts && window.upfCustomFonts.i18n) || {}
  );

  /**
   * One shared <style> element holds every row's preview face. Rewriting it
   * wholesale on change is cheaper than tracking per-row nodes, and there are
   * never more faces here than an admin typed by hand.
   */
  function writePreviewRules() {
    if (!$previewStyle) {
      $previewStyle = $('<style id="upf-custom-fonts-preview"></style>').appendTo('head');
    }

    var css = '';

    Object.keys(previewRules).forEach(function (key) {
      css += previewRules[key];
    });

    $previewStyle.text(css);
  }

  /**
   * A URL is only allowed into the preview stylesheet if it cannot close the
   * url() it is written into. Anything else simply gets no preview.
   */
  function safeUrl(url) {
    url = $.trim(url || '');

    if (!url || /["'\\()\s]/.test(url)) {
      return '';
    }

    if (!/^(https?:)?\/\//.test(url) && url.charAt(0) !== '/') {
      return '';
    }

    return url;
  }

  function formatOf(url) {
    var ext = url.split('?')[0].split('#')[0].split('.').pop().toLowerCase();

    return (
      {
        woff2: 'woff2',
        woff: 'woff',
        ttf: 'truetype',
        otf: 'opentype'
      }[ext] || ''
    );
  }

  function initRow($row) {
    if ($row.data('upf-custom-fonts-row')) {
      return;
    }
    $row.data('upf-custom-fonts-row', true);

    // The repeater's clone button copies a row's markup without its data or
    // its handlers, so a cloned row arrives carrying the original's preview
    // node and nothing to drive it. Drop it and build this row its own.
    $row.children('.upf-custom-fonts__preview').remove();

    var $family = $row.find('[name$="[family]"]');
    var $weight = $row.find('[name$="[weight]"]');
    var $style = $row.find('[name$="[style]"]');
    var $file = $row.find('[name$="[file]"]');

    if (!$family.length || !$file.length) {
      return;
    }

    var key = 'upf-preview-' + ++previewSeq;
    var $preview = $(
      '<div class="upf-custom-fonts__preview" aria-hidden="true">' +
        '<span class="upf-custom-fonts__preview-sample"></span>' +
        '<span class="upf-custom-fonts__preview-note"></span>' +
        '</div>'
    ).appendTo($row);

    var $sample = $preview.find('.upf-custom-fonts__preview-sample');
    var $note = $preview.find('.upf-custom-fonts__preview-note');

    var refresh = function () {
      var url = safeUrl($file.val());
      var format = url ? formatOf(url) : '';
      var name = $.trim($family.val() || '');
      var weight = $weight.val() || '400';
      var style = $style.val() || 'normal';

      $sample.text(name || i18n.unnamed);

      if (!url || !format) {
        delete previewRules[key];
        writePreviewRules();
        $preview.removeClass('is-ready');
        $note.text(url ? i18n.unsupported : i18n.pick);
        $sample.css({ fontFamily: '', fontWeight: '', fontStyle: '' });
        return;
      }

      previewRules[key] =
        '@font-face{font-family:"' +
        key +
        '";src:url("' +
        url +
        '") format("' +
        format +
        '");font-weight:' +
        weight +
        ';font-style:' +
        style +
        ';font-display:swap;}';

      writePreviewRules();

      $preview.addClass('is-ready');
      $note.text('');
      $sample.css({ fontFamily: '"' + key + '"', fontWeight: weight, fontStyle: style });
    };

    $family.add($weight).add($style).add($file).on('change keyup', refresh);
    refresh();
  }

  /**
   * Every family name already in the list, so typing the bold cut of a
   * typeface offers the exact spelling of the regular one.
   */
  function refreshDatalist($field, listId) {
    var names = {};

    $field.find('.upf-repeater-wrapper [name$="[family]"]').each(function () {
      var name = $.trim($(this).val() || '');
      if (name) {
        names[name] = true;
      }
    });

    var $list = $('#' + listId);

    if (!$list.length) {
      $list = $('<datalist id="' + listId + '"></datalist>').appendTo($field);
    }

    $list.empty();

    Object.keys(names).forEach(function (name) {
      $list.append($('<option></option>').attr('value', name));
    });
  }

  $.fn.upf_field_custom_fonts = function () {
    return this.each(function () {
      var $field = $(this);

      if ($field.data('upf-custom-fonts')) {
        return;
      }
      $field.data('upf-custom-fonts', true);

      // Ordering, add, clone, remove and name re-indexing, unchanged.
      //
      // Handed the inner .upf-custom-fonts element, not the field wrapper:
      // that is where the repeater DOM lives, and upf_field_repeater() reaches
      // for the wrapper, template and add button as its own children.
      var $repeater = $field.find('.upf-custom-fonts').first();

      if ($repeater.length && typeof $repeater.upf_field_repeater === 'function') {
        $repeater.upf_field_repeater();
      }

      var listId = 'upf-custom-fonts-list-' + ++previewSeq;

      var scan = function () {
        $field.find('.upf-repeater-wrapper > .upf-repeater-item > .upf-custom-fonts__row').each(function () {
          initRow($(this));
        });

        $field.find('.upf-repeater-wrapper [name$="[family]"]').attr('list', listId);
        refreshDatalist($field, listId);
      };

      scan();

      // A row added or cloned by the repeater arrives without a preview, and
      // an edited name changes what the datalist should offer. Both are
      // deferred: the repeater appends the row after its own click handler
      // returns, and rebuilding the datalist per keystroke is wasted work.
      var rescan = null;
      var schedule = function () {
        window.clearTimeout(rescan);
        rescan = window.setTimeout(scan, 150);
      };

      $field.on('click', '.upf-repeater-add, .upf-repeater-clone, .upf-repeater-remove', schedule);
      $field.on('change', '[name$="[family]"]', schedule);
    });
  };

  function boot($context) {
    $context.find(SELECTOR).addBack(SELECTOR).upf_field_custom_fonts();
  }

  $(function () {
    boot($(document));
  });

  // Sections are initialised lazily as their tab is opened; this is the event
  // the framework fires once a container's fields have been booted.
  $(document).on('upf-reload-script', function (event, $context) {
    boot($($context || document));
  });
})(jQuery);
