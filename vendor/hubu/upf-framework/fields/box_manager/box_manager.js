/**
 * Field: box_manager
 *
 * Drag to reorder, click to toggle, gear to open a row's settings drawer.
 *
 * The field ships its own behaviour rather than joining assets/js/main.js
 * because the panel loads main.min.js in every normal install, so a change
 * there would need the minified bundle rebuilt to take effect.
 *
 * The rendered markup already carries the saved values and submits in the
 * order it was printed, so a failure to load this file costs the drag and the
 * toggle — never the data.
 */
(function ($) {
  'use strict';

  var SELECTOR = '.upf-field-box_manager .upf-box-manager';

  function initSortable($manager) {
    var $list = $manager.find('> .upf-box-manager__list');

    if (!$list.length || typeof $list.sortable !== 'function') {
      return;
    }

    $list.sortable({
      handle: '.upf-box-manager__handle',
      items: '> .upf-box-manager__row',
      placeholder: 'ui-sortable-placeholder',
      forcePlaceholderSize: true,
      tolerance: 'pointer',
      start: function (event, ui) {
        ui.item.addClass('is-dragging');
        ui.placeholder.height(ui.item.outerHeight());
      },
      stop: function (event, ui) {
        ui.item.removeClass('is-dragging');
      },
      update: function () {
        // Row order is submission order — the inputs travelled with the <li>,
        // so there is no index to rewrite here. This only tells the
        // customizer, when we are inside it, that something changed.
        if (typeof $manager.upf_customizer_refresh === 'function') {
          $manager.upf_customizer_refresh();
        }
        $manager.closest('form').trigger('change');
      }
    });
  }

  function setToggle($toggle, on) {
    $toggle
      .toggleClass('upf--active', on)
      .attr('aria-checked', on ? 'true' : 'false')
      .closest('.upf-box-manager__row')
      .toggleClass('is-enabled', on)
      .toggleClass('is-disabled', !on);

    $toggle.find('input').val(on ? '1' : '0').trigger('change');
  }

  function initToggles($manager) {
    $manager.on('click', '.upf-box-manager__toggle', function () {
      var $toggle = $(this);
      setToggle($toggle, !$toggle.hasClass('upf--active'));
    });

    // A role="switch" is expected to answer to Space and Enter.
    $manager.on('keydown', '.upf-box-manager__toggle', function (event) {
      if (event.which !== 32 && event.which !== 13) {
        return;
      }
      event.preventDefault();
      var $toggle = $(this);
      setToggle($toggle, !$toggle.hasClass('upf--active'));
    });
  }

  function initDrawers($manager) {
    $manager.on('click', '.upf-box-manager__gear', function () {
      var $gear = $(this);
      var $row = $gear.closest('.upf-box-manager__row');
      var $body = $row.find('> .upf-box-manager__body');
      var open = !$row.hasClass('is-open');

      $row.toggleClass('is-open', open);
      $gear.attr('aria-expanded', open ? 'true' : 'false');

      // Nested fields are in the DOM from the start, but UPF initialises a
      // field by walking its parent's *children*, so anything this deep was
      // skipped. Hand it to the framework the first time the drawer opens,
      // exactly as the accordion field does.
      if (open && !$body.data('upf-booted')) {
        if (typeof $body.upf_reload_script === 'function') {
          $body.upf_reload_script();
        }
        $body.data('upf-booted', true);
      }
    });
  }

  $.fn.upf_field_box_manager = function () {
    return this.each(function () {
      var $manager = $(this);

      if ($manager.data('upf-box-manager')) {
        return;
      }
      $manager.data('upf-box-manager', true);

      initSortable($manager);
      initToggles($manager);
      initDrawers($manager);
    });
  };

  $(function () {
    $(SELECTOR).upf_field_box_manager();
  });
})(jQuery);
