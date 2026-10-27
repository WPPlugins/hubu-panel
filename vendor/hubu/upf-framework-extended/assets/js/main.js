;(function( $, window, document, undefined ) {
  'use strict';

  //
  // Constants
  //
  var UPF = UPF || {};

  UPF.helper = {

    pregQuote: function( str ) {
      return (str+'').replace(/(\[|\])/g, "\\$1");
    },

    nameNestedReplace: function( $selector, fieldId ) {

      var checks = [];
      var regex  = new RegExp(UPF.helper.pregQuote(fieldId +'[\\d+]'), 'g');

      $selector.find(':radio').each(function() {
        if ( this.checked || this.orginal_checked ) {
          this.orginal_checked = true;
        }
      });

      $selector.each( function( index ) {
        $(this).find(':input').each(function() {
          this.name = this.name.replace(regex, fieldId +'['+ index +']');
          if ( this.orginal_checked ) {
            this.checked = true;
          }
        });
      });

    },

  };

  //
  // Field: group extend
  //
  $.fn.upf_field_group_extend = function() {
    return this.each( function() {

      var $this     = $(this),
          $wrapper  = $this.find('.upf-group-extend-wrapper'),
          // Upgrade links are plain links: they open nothing here.
          $buttons  = $this.find('.upf-group-extend-tab-button').not('.upf-group-extend-tab-button--pro'),
          $contents = $this.find('.upf-group-extend-tab-content'),
          $clones   = $contents.upf_clone(),
          fieldId   = $wrapper.data('field-id');

      //
      // tab buttons event
      //
      $buttons.each( function() {

        var $button  = $(this);
        var $content = $contents.eq( $button.index() );

        $button.on('click', function( e ) {

          e.preventDefault();

          if ( ! $content.data('inited') ) {
            $content.find('.upf-group-extend-content').upf_reload_script();
            $content.data('inited', true);
          }

          if ( $button.hasClass('upf-group-extend-icon-rotate') ) {

            $button.removeClass('upf-group-extend-icon-rotate is-active');

            $contents.hide();

          } else {

            $buttons.removeClass('upf-group-extend-icon-rotate is-active');

            $button.addClass('upf-group-extend-icon-rotate is-active');

            $content.show().siblings().hide();

          }

        });

      });

      //
      // ui-accordion
      //
      $wrapper.accordion({
        header: '.upf-group-extend-title',
        collapsible : true,
        active: false,
        animate: false,
        heightStyle: 'content',
        icons: {
          'header': 'upf-group-extend-header-icon fas fa-angle-right',
          'activeHeader': 'upf-group-extend-header-icon fas fa-angle-down'
        },
        activate: function( event, ui ) {

          var $panel  = ui.newPanel;
          var $header = ui.newHeader;

          if ( $panel.length && ! $panel.data( 'opened' ) ) {

            var $item    = $panel.closest('.upf-group-extend-item');
            var $title   = $item.find('> .upf-group-extend-title > .upf-group-extend-title-by');
            var $content = $item.find('> .upf-group-extend-content');

            $content.find('[data-depend-id="'+ $title.data('title-by') +'"]:input').on('change keyup upf.keyup', function() {
              $title.html( $(this).val() );
              console.log('here');
            });

            $panel.upf_reload_script();
            $panel.data( 'opened', true );
            $panel.data( 'retry', false );

          } else if ( $panel.data( 'retry' ) ) {

            $panel.upf_reload_script_retry();
            $panel.data( 'retry', false );

          }

        }
      });

      //
      // wrapper sortable
      //
      $wrapper.sortable({
        handle: '.upf-group-extend-title',
        cursor: 'move',
        placeholder: 'upf-group-extend-placeholder',
        forcePlaceholderSize: true,
        connectWith: '.upf-group-extend-nested',
        start: function( event, ui ) {

          $wrapper.accordion({ active:false });
          $wrapper.sortable('refreshPositions');
          ui.item.children('.upf-group-extend-content').data('retry', true);

        },
        update: function( event, ui ) {

          UPF.helper.nameNestedReplace( $wrapper.find('.upf-group-extend-item'), fieldId );

        }
      });

      //
      // nested sortable
      //
      var nestedSortableOptions = {
        handle: '.upf-group-extend-title',
        helper: 'original',
        cursor: 'move',
        placeholder: 'upf-group-extend-placeholder',
        forcePlaceholderSize: true,
        connectWith: [$wrapper,'.upf-group-extend-nested'],
        update: function( event, ui ) {

          var $content = ui.item.find('> .upf-group-extend-content')
          var $group   = $content.find('.upf--group :input');
          var $depend  = $content.find('.upf--depend :input');

          if ( $group.val() === 'yes' ) {

            $(ui.sender).sortable('cancel');

          } else {

            var dependValue = ( ui.sender !== null ) ? 'yes' : 'no';

            $depend.val( dependValue ).trigger('change');

          }

          UPF.helper.nameNestedReplace( $wrapper.find('.upf-group-extend-item'), fieldId );

        },
      };

      $wrapper.find('.upf-group-extend-nested').sortable(nestedSortableOptions);

      //
      // add group item
      //
      $this.find('.upf-group-extend-add-item').on('click', function( e ) {

        e.preventDefault();

        var count = $wrapper.find('.upf-group-extend-item').length;

        var $tabContent = $(this).closest('.upf-group-extend-tab-content');

        var tabContentFieldId = $tabContent.data('field-id');

        var $clonedItem = $tabContent.find('.upf-group-extend-item').upf_clone(false);

        $clonedItem.find(':input[name!="_pseudo"]').each( function() {
          this.name = this.name.replace( '___', '' ).replace( tabContentFieldId, fieldId +'['+ count +']');
        });

        var $clonedTitle = $clonedItem.find('> .upf-group-extend-title > .upf-group-extend-title-by');

        var $clonedContent = $clonedItem.find('> .upf-group-extend-content');

        $clonedTitle.html($clonedContent.find('[data-depend-id="'+ $clonedTitle.data('title-by') +'"]:input').val());

        $wrapper.append($clonedItem);

        var $clonedNested = $clonedItem.find('.upf-group-extend-nested');

        if ( $clonedNested.length ) {
          $clonedNested.sortable(nestedSortableOptions);
        }

        $wrapper.accordion('refresh');

        $buttons.eq($tabContent.index()).trigger('click');

        $tabContent.find('.upf-group-extend-item').html( $clones.eq( $tabContent.index() ).find('.upf-group-extend-item').html() );

        $tabContent.data('opened', true);
        $tabContent.data('inited', false);

      });

      //
      // remove group item
      //
      $wrapper.on('click', '.upf-group-extend-remove', function( e ) {

        var $item = $(this).closest('.upf-group-extend-item');

        var $clonedItems = $item.find('.upf-group-extend-item').upf_clone(false);

        if ( $clonedItems.length ) {

          var index = $item.index();

          if ( index === 0 ) {
            $clonedItems.prependTo($wrapper);
          } else {
            $clonedItems.insertAfter($wrapper.children().eq(index-1));
          }

          $wrapper.accordion('refresh');

        }

        $item.remove();

        UPF.helper.nameNestedReplace( $wrapper.find('.upf-group-extend-item'), fieldId );

      });

      $wrapper.on('keydown', '.upf-group-extend-remove', function( e ) {

        if ( e.key === 'Enter' || e.key === ' ' ) {
          e.preventDefault();
          $(this).trigger('click');
        }

      });

      //
      // enable/disable button event
      //
      $wrapper.on('click', '.upf-group-extend-enable', function( e ) {

        var $input = $(this).closest('.upf-group-extend-item').find('> .upf-group-extend-content > .upf--enable :input');
        var $value = ( $input.val() === 'yes' ) ? 'no' : 'yes';

        $input.val($value).trigger('change');

      });


    });
  };

  //
  // Field: form builder
  //
  $.fn.upf_field_form_builder = function() {
    return this.each( function() {

      var $this     = $(this),
          $elements = $this.find('.upf-form-builder-elements > .upf-form-builder-element'),
          $items    = $this.find('.upf-form-builder-items'),
          fieldId   = $items.data('field-id'),
          uniqueId  = $items.data('unique-id');

      //
      // ui-draggable
      //
      $elements.draggable({
        helper: 'clone',
        connectToSortable: $items,
        start: function(event, ui){

          if ( ui.helper && ui.helper.parent().hasClass('upf-form-builder-elements') ) {
            ui.helper.css({'width': $(event.target).outerWidth(), 'height': $(event.target).outerHeight()});
          }

        },
        stop: function( event, ui ) {

          if ( ui.helper && ui.helper.parent().hasClass('upf-form-builder-items') ) {

            ui.helper.find('.upf-form-builder-element-title').addClass('upf-form-builder-element-title-hidden');
            ui.helper.find('.upf-form-builder-item').removeClass('upf-form-builder-item-hidden');
            ui.helper.removeAttr('style').addClass('upf-form-builder-element-disabled');

            $items.accordion('refresh');
            $items.accordion({active: ui.helper.index()});
            $items.sortable('refreshPositions');

          }

        },
      });

      //
      // ui-accordion
      //
      $items.accordion({
        active: false,
        animate: false,
        collapsible: true,
        header: '.upf-form-builder-item-title',
        heightStyle: 'content',
        icons: {
          'header': 'upf-form-builder-accordion-icon fas fa-angle-right',
          'activeHeader': 'upf-form-builder-accordion-icon fas fa-angle-down'
        },
        activate: function( event, ui ) {

          var $panel  = ui.newPanel;
          var $header = ui.newHeader;

          if ( $panel.length && ! $panel.data( 'opened' ) ) {

            var $item    = $panel.closest('.upf-form-builder-item');
            var $title   = $item.find('> .upf-form-builder-item-title > .upf-form-builder-item-title-by');
            var $content = $item.find('> .upf-form-builder-item-content');

            $content.find('[data-depend-id="'+ $title.data('title-by') +'"]:input').on('change keyup upf.keyup', function() {
              $title.html( $(this).val() );
            }).trigger('upf.keyup');

            $content.upf_reload_script();
            $content.data( 'retry', false );
            $panel.data( 'opened', true );

          } else if ( $panel.data( 'retry' ) ) {

            $content.upf_reload_script_retry();
            $content.data( 'retry', false );

          }

        }
      });

      //
      // ui-sortable
      //
      $items.sortable({
        axis: 'y',
        handle: '.upf-form-builder-item-sortable',
        helper: 'original',
        cursor: 'move',
        placeholder: 'upf-form-builder-sortable-placeholder',
        connectWith: $elements,
        start: function( event, ui ) {

          $items.accordion({active: false});
          $items.sortable('refreshPositions');
          ui.item.children('.upf-form-builder-item-content').data('retry', true);

        },
        update: function( event, ui ) {

          if ( ui.item.hasClass('ui-draggable') ) {

            ui.item.find(':input[name!="_pseudo"]').each( function() {
              this.name = this.name.replace( '___', '' );
            });

            ui.item.removeClass('ui-draggable');

          }

          UPF.helper.nameNestedReplace( $items.children(), fieldId );

        },
      });

      //
      // remove item
      //
      $items.on('click', '.upf-form-builder-item-remove', function() {

        if ( confirm( $(this).data('confirm') ) ) {
          $(this).closest('.upf-form-builder-item').remove();
          UPF.helper.nameNestedReplace( $items.children(), fieldId );
        } else {
          return false;
        }

      });

      $items.on('keydown', '.upf-form-builder-item-remove', function( e ) {

        if ( e.key === 'Enter' || e.key === ' ' ) {
          e.preventDefault();
          $(this).trigger('click');
        }

      });

    });

  };

  //
  // Field: resource manager
  //
  $.fn.upf_field_resource_manager = function() {
    return this.each( function() {

      var $container = $(this),
          $formPanel = $container.find('.upf-rm-form-panel'),
          $formBody  = $formPanel.find('.upf-rm-form-body'),
          $listBody  = $container.find('.upf-rm-items'),
          $search    = $container.find('.upf-rm-search'),
          $msg       = $container.find('.upf-rm-form-message'),
          $editId    = $container.find('.upf-rm-edit-id'),
          $formTitle = $container.find('.upf-rm-form-title');

      // The Add New panel is rendered once, server-side, with each field's
      // configured default already applied. Snapshot that pristine state at
      // load so a reset can restore the defaults rather than blanking every
      // input — otherwise Add New opens with required fields (e.g. Status)
      // empty and multi-selects stripped of their default selection.
      var formDefaults = [];

      $formBody.find(':input[name]').each(function() {
        var $input = $(this);
        formDefaults.push({
          input:    this,
          value:    $input.val(),
          checked:  $input.prop('checked'),
          switcher: $input.closest('.upf--switcher').hasClass('upf--active')
        });
      });

      function showMsg( text, type ) {
        $msg.removeClass('success error').addClass(type).text(text);
        setTimeout(function(){ $msg.text(''); }, 4000);
      }

      function setRmAccordionState( $item, isOpen ) {
        var $title = $item.children('.upf-rm-title');
        var $icon  = $title.find('.upf-group-extend-header-icon');

        if ( isOpen ) {
          $title.addClass('ui-accordion-header-active');
          $icon.removeClass('fa-angle-right').addClass('fa-angle-down');
        } else {
          $title.removeClass('ui-accordion-header-active');
          $icon.removeClass('fa-angle-down').addClass('fa-angle-right');
        }
      }

      function closeRmItem( $item ) {
        $item.removeClass('upf-rm-item-open')
          .find('.upf-rm-item-content').slideUp(150);
        setRmAccordionState( $item, false );
      }

      function collectFormData() {
        var data = {};
        $formBody.find(':input[name]').each(function() {
          var name = $(this).attr('name');
          var raw  = name.match(/\[([^\]]+)\]/);
          if ( ! raw ) { return; }
          var key = raw[1];
          if ( $(this).attr('type') === 'checkbox' ) {
            data[key] = $(this).is(':checked') ? '1' : '0';
          } else if ( $(this).attr('type') === 'radio' ) {
            if ( $(this).is(':checked') ) { data[key] = $(this).val(); }
          } else if ( $(this).is('select[multiple]') ) {
            data[key] = $(this).val() || [];
          } else {
            // Get content from TinyMCE if this is a wp_editor textarea.
            var $editor = $(this).closest('.upf-wp-editor');
            if ( $editor.length && typeof window.tinymce !== 'undefined' ) {
              var ed = window.tinymce.get( $(this).attr('id') );
              if ( ed ) { data[key] = ed.getContent(); return; }
            }
            data[key] = $(this).val();
          }
        });
        return data;
      }

      function resetForm() {
        $.each(formDefaults, function( i, snapshot ) {

          var $input = $(snapshot.input);

          if ( $input.attr('type') === 'checkbox' || $input.attr('type') === 'radio' ) {
            $input.prop('checked', snapshot.checked);
            return;
          }

          var $switcher = $input.closest('.upf--switcher');

          if ( $switcher.length ) {
            $input.val(snapshot.value);
            $switcher.toggleClass('upf--active', !! snapshot.switcher);
            return;
          }

          $input.val(snapshot.value);

          // Restore TinyMCE if this is a wp_editor textarea.
          var $editor = $input.closest('.upf-wp-editor');
          if ( $editor.length && typeof window.tinymce !== 'undefined' ) {
            var ed = window.tinymce.get( $input.attr('id') );
            if ( ed ) { ed.setContent( snapshot.value || '' ); }
          }
        });

        // Re-sync dependent UI to the restored values. Chosen redraws only
        // on its own 'chosen:updated' event — a plain change won't move the
        // visible chips — and UPF's dependency rules listen on change.
        $formBody.find('select')
          .trigger('change')
          .trigger('upf.change')
          .trigger('chosen:updated');

        $editId.val(0);
        $formTitle.text(upfRmL10n.addNew);
      }

      function fillForm( record ) {
        $formBody.find(':input[name]').each(function() {
          var name = $(this).attr('name');
          var raw  = name.match(/\[([^\]]+)\]/);
          if ( ! raw ) { return; }
          var key = raw[1];
          var val = record[key];
          if ( val === undefined || val === null ) { val = ''; }

          if ( $(this).attr('type') === 'checkbox' ) {
            $(this).prop('checked', val == '1' || val === true);
          } else if ( $(this).attr('type') === 'radio' ) {
            $(this).prop('checked', $(this).val() == val);
          } else if ( $(this).is('select[multiple]') ) {
            var arr;
            if ( typeof val === 'string' ) {
              try { arr = JSON.parse(val); } catch(e) { arr = val.split(','); }
            } else {
              arr = val;
            }
            $(this).val($.isArray(arr) ? arr : []);
          } else {
            $(this).val(val);
            // Update UPF switcher UI if this is a switcher hidden input.
            var $switcher = $(this).closest('.upf--switcher');
            if ( $switcher.length ) {
              $switcher.toggleClass('upf--active', val == '1' || val === '1' || val === true);
            }
            // Update TinyMCE if this is a wp_editor textarea.
            var $editor = $(this).closest('.upf-wp-editor');
            if ( $editor.length && typeof window.tinymce !== 'undefined' ) {
              var ed = window.tinymce.get( $(this).attr('id') );
              if ( ed ) { ed.setContent(val || ''); }
            }
          }
        });
      }

      // Rows are replaced wholesale on every refresh, so any prior selection
      // is gone with them — re-derive the bulk bar from what is on screen now.
      function syncBulkState() {
        var checked = $listBody.find('.upf-rm-helper-cb input:checked').length;
        $container.find('.upf-rm-bulk-delete').toggle(checked > 0);
        $container.find('.upf-rm-bulk-count').text(checked > 0 ? checked : '');
      }

      // Refreshing swaps out every row. If something the reader is looking at
      // lives in that markup — an open editor, the confirmation shown inside
      // it — the page collapses under them. `anchorId` re-finds a row after
      // the swap and `anchor` names an element that survives it; either one
      // is held at the same viewport offset so the page does not jump.
      function refreshList(options) {

        options = options || {};

        var anchorId     = options.anchorId || null;
        var $anchor      = options.anchor || null;
        var anchorOffset = null;

        var $before = anchorId
          ? $listBody.find('.upf-rm-item[data-id="' + anchorId + '"]')
          : $anchor;

        if ( $before && $before.length ) {
          anchorOffset = $before.offset().top - $(window).scrollTop();
        }

        var page    = $container.find('.upf-rm-current-page').val() || 1;
        var perPage = $container.find('.upf-rm-per-page').val();
        var search  = $search.val() || '';
        var orderby = $container.find('.upf-rm-orderby').val();
        var order   = $container.find('.upf-rm-order').val();
        var filter  = $container.find('.upf-rm-filter-value').val() || '';

        $container.find('.upf-rm-list-shell').addClass('is-loading');

        $.post(upf_rm_config.ajax_url, {
          action: 'upf_rm_list',
          nonce:  upf_rm_config.nonce,
          option_id: upf_rm_config.option_id,
          page:   page,
          per_page: perPage,
          search: search,
          orderby: orderby,
          order:  order,
          filter: filter
        }, function(res) {
          if ( res.success ) {
            $listBody.html(res.data.html);

            // The server re-renders the pager and stats wholesale: page counts
            // and totals both shift when the result set is scoped, so patching
            // them field-by-field on the client just drifts out of sync.
            $container.find('.upf-rm-pagination-slot').html(res.data.pagination || '');
            $container.find('.upf-rm-stats-slot').html(res.data.stats || '');
            $container.find('.upf-rm-current-page').val(res.data.page);

            if ( res.data.counts ) {
              $.each(res.data.counts, function(id, count) {
                $container.find('[data-filter-count="' + id + '"]').text(count);
              });
            }

            syncBulkState();

            if ( anchorOffset !== null ) {
              var $after = anchorId
                ? $listBody.find('.upf-rm-item[data-id="' + anchorId + '"]')
                : $anchor;

              if ( $after && $after.length ) {
                $(window).scrollTop( $after.offset().top - anchorOffset );
              }
            }
          }
        }).always(function() {
          $container.find('.upf-rm-list-shell').removeClass('is-loading');
        });
      }

      // ── Filter tabs ───────────────────────────────────────────
      $container.on('click', '.upf-rm-filter', function() {
        var $btn = $(this);
        if ( $btn.hasClass('is-active') ) { return; }

        $container.find('.upf-rm-filter')
          .removeClass('is-active')
          .attr('aria-selected', 'false');
        $btn.addClass('is-active').attr('aria-selected', 'true');

        $container.find('.upf-rm-filter-value').val($btn.data('filter'));
        $container.find('.upf-rm-current-page').val(1);
        refreshList();
      });

      // ── Sort controls ─────────────────────────────────────────
      // Clicking the active control flips direction; clicking another
      // switches column and starts descending.
      $container.on('click', '.upf-rm-sort', function() {
        var $btn    = $(this);
        var orderby = $btn.data('orderby');
        var order   = 'DESC';

        if ( $btn.hasClass('is-active') ) {
          order = ($btn.data('order') === 'DESC') ? 'ASC' : 'DESC';
        }

        $btn.data('order', order);
        $container.find('.upf-rm-sort')
          .removeClass('is-active is-asc')
          .attr('aria-pressed', 'false');
        $btn.addClass('is-active').attr('aria-pressed', 'true');
        if ( order === 'ASC' ) { $btn.addClass('is-asc'); }

        $container.find('.upf-rm-orderby').val(orderby);
        $container.find('.upf-rm-order').val(order);
        $container.find('.upf-rm-current-page').val(1);
        refreshList();
      });

      // ── Empty-state actions ───────────────────────────────────
      $container.on('click', '.upf-rm-empty-clear', function() {
        $search.val('');
        $container.find('.upf-rm-search-box').removeClass('has-value');
        $container.find('.upf-rm-current-page').val(1);
        refreshList();
      });

      $container.on('click', '.upf-rm-empty-add', function() {
        $container.find('.upf-rm-add-new').trigger('click');
      });

      // Add New — toggle behaviour matching group_extend tab button
      var formInited = false;
      var $addBtn    = $container.find('.upf-rm-add-new');

      function closeForm() {
        $formPanel.slideUp(200);
        resetForm();
        $addBtn.removeClass('is-active');
      }

      // UPF's reload helper only walks DIRECT children when initialising
      // field plugins (chosen, pickers, editors), so a sectioned form — where
      // the fields sit inside .upf-rm-form-section-body — must hand it each
      // section body rather than the form root. Unsectioned forms are
      // unchanged: the root is its own single target.
      function reloadFormScripts($root) {

        var $targets = $root.find('.upf-rm-form-section-body');

        if ( ! $targets.length ) {
          $root.upf_reload_script();
          return $root;
        }

        // Initialise field plugins per section, but skip UPF's dependency
        // pass — it resolves rules only within the element it was called on,
        // so section-scoped rules can never see a controller living in a
        // different section. Bind them once across the whole form instead.
        $targets.upf_reload_script({ dependency: false });
        initFormDependencies($root);

        return $targets;
      }

      // Rebuild of UPF's upf_dependency() with the whole form as the scope.
      // Mirrors its ruleset construction, but collects [data-controller]
      // fields from every section and resolves [data-depend-id] against the
      // form root, so cross-section rules evaluate correctly.
      function initFormDependencies($root) {

        var $fields = $root.find('.upf-rm-form-section-body > [data-controller]');

        if ( ! $fields.length || ! $.upf_deps ) { return; }

        var normalRuleset = $.upf_deps.createRuleset(),
            globalRuleset = $.upf_deps.createRuleset(),
            normalDepends = [],
            globalDepends = [];

        $fields.each( function() {

          var $field      = $(this),
              controllers = String($field.data('controller')).split('|'),
              conditions  = String($field.data('condition')).split('|'),
              values      = String($field.data('value')).split('|'),
              isGlobal    = $field.data('depend-global') ? true : false,
              ruleset     = isGlobal ? globalRuleset : normalRuleset;

          $.each(controllers, function( index, dependId ) {

            ruleset = ruleset.createRule(
              '[data-depend-id="'+ dependId +'"]',
              conditions[index] || conditions[0],
              values[index] || ''
            );

            ruleset.include($field);

            if ( isGlobal ) {
              globalDepends.push(dependId);
            } else {
              normalDepends.push(dependId);
            }

          });

        });

        if ( normalDepends.length ) {
          $.upf_deps.enable($root, normalRuleset, normalDepends);
        }

        if ( globalDepends.length ) {
          $.upf_deps.enable($('body'), globalRuleset, globalDepends);
        }
      }

      function openForm() {
        $formPanel.slideDown(200, function() {
          if ( ! formInited ) {
            formInited = true;
            reloadFormScripts($formBody);
          }
          $formBody.find(':input:visible').first().focus();
        });
        $addBtn.addClass('is-active');
      }

      $container.on('click', '.upf-rm-add-new', function(e) {
        e.preventDefault();
        if ( $(this).hasClass('is-active') ) {
          closeForm();
        } else {
          resetForm();
          openForm();
        }
      });

      // Cancel / Close
      $container.on('click', '.upf-rm-cancel-btn, .upf-rm-form-close', function(e) {
        e.preventDefault();
        closeForm();
      });

      // Save
      $container.on('click', '.upf-rm-save-btn', function(e) {
        e.preventDefault();
        var data = collectFormData();
        var id   = parseInt($editId.val()) || 0;

        $(this).prop('disabled', true).find('span').text(upfRmL10n.saving);

        $.post(upf_rm_config.ajax_url, {
          action: 'upf_rm_save',
          nonce:  upf_rm_config.nonce,
          option_id: upf_rm_config.option_id,
          id:     id,
          data:   data
        }, function(res) {
          $container.find('.upf-rm-save-btn').prop('disabled', false).find('span').text(upfRmL10n.save);
          if ( res.success ) {
            showMsg(res.data.message, 'success');
            setTimeout(function() {
              closeForm();
              refreshList({ anchor: $container.find('.upf-rm-action-bar') });
            }, 1400);
          } else {
            showMsg(res.data.message, 'error');
          }
        }).fail(function() {
          $container.find('.upf-rm-save-btn').prop('disabled', false).find('span').text(upfRmL10n.save);
          showMsg('Request failed.', 'error');
        });
      });

      // ── Accordion: click on title to toggle inline edit form ──
      $container.on('click', '.upf-rm-title', function(e) {
        // Don't toggle if clicking checkbox or delete button
        if ( $(e.target).closest('.upf-rm-helper-cb, .upf-group-extend-remove, .upf-rm-delete').length ) { return; }
        e.preventDefault();

        var $item    = $(this).closest('.upf-rm-item');
        var $content = $item.find('.upf-rm-item-content');
        var id       = $item.data('id');
        var isOpen   = $item.hasClass('upf-rm-item-open');

        // Close all other open items
        $listBody.find('.upf-rm-item-open').not($item).each(function() {
          closeRmItem( $(this) );
        });

        if ( isOpen ) {
          closeRmItem( $item );
          return;
        }

        // Load record and render form if not yet inited
        if ( ! $item.data('form-inited') ) {
          $item.data('form-inited', true);
          $.post(upf_rm_config.ajax_url, {
            action: 'upf_rm_get_form',
            nonce:  upf_rm_config.nonce,
          option_id: upf_rm_config.option_id,
            id:     id
          }, function(res) {
            if ( res.success ) {
              var $formBody = $item.find('.upf-rm-item-form-body');
              $formBody.html(res.data.html);
              reloadFormScripts($formBody);
              $item.addClass('upf-rm-item-open');
              setRmAccordionState( $item, true );
              $content.slideDown(200);
            } else {
              $item.data('form-inited', false);
              alert(res.data.message);
            }
          });
        } else {
          $item.addClass('upf-rm-item-open');
          setRmAccordionState( $item, true );
          $content.slideDown(200);
        }
      });

      // ── Inline save ─────────────────────────────────────────
      $container.on('click', '.upf-rm-item-save-btn', function(e) {
        e.preventDefault();
        var $item    = $(this).closest('.upf-rm-item');
        var $formBody= $item.find('.upf-rm-item-form-body');
        var $msg     = $item.find('.upf-rm-form-message');
        var id       = $item.data('id');
        var data     = {};

        $formBody.find(':input[name]').each(function() {
          var raw = $(this).attr('name').match(/\[([^\]]+)\]/);
          if ( ! raw ) { return; }
          var key = raw[1];
          if ( $(this).attr('type') === 'checkbox' ) {
            data[key] = $(this).is(':checked') ? '1' : '0';
          } else if ( $(this).attr('type') === 'radio' ) {
            if ( $(this).is(':checked') ) { data[key] = $(this).val(); }
          } else if ( $(this).is('select[multiple]') ) {
            data[key] = $(this).val() || [];
          } else {
            var ed = (typeof tinymce !== 'undefined') ? tinymce.get($(this).attr('id')) : null;
            data[key] = ed ? ed.getContent() : $(this).val();
          }
        });

        $(this).prop('disabled', true).find('span').text(upfRmL10n.saving);
        var $btn = $(this);

        $.post(upf_rm_config.ajax_url, {
          action: 'upf_rm_save',
          nonce:  upf_rm_config.nonce,
          option_id: upf_rm_config.option_id,
          id:     id,
          data:   data
        }, function(res) {
          $btn.prop('disabled', false).find('span').text(upfRmL10n.save);
          if ( res.success ) {
            $msg.removeClass('error').addClass('success').text(res.data.message);
            // Deliberately delayed: refreshList() replaces this row, taking
            // the message with it, so refreshing straight away meant the save
            // only ever registered as the page moving.
            setTimeout(function() { refreshList({ anchorId: id }); }, 1400);
          } else {
            $msg.removeClass('success').addClass('error').text(res.data.message);
          }
        }).fail(function() {
          $btn.prop('disabled', false).find('span').text(upfRmL10n.save);
          $msg.removeClass('success').addClass('error').text('Request failed.');
        });
      });

      // ── Inline cancel ────────────────────────────────────────
      $container.on('click', '.upf-rm-item-cancel-btn', function(e) {
        e.preventDefault();
        closeRmItem( $(this).closest('.upf-rm-item') );
      });

      // Delete
      $container.on('click', '.upf-rm-delete', function(e) {
        e.preventDefault();
        if ( ! confirm(upfRmL10n.confirmDelete) ) { return; }
        var id = $(this).closest('.upf-rm-item').data('id');

        $.post(upf_rm_config.ajax_url, {
          action: 'upf_rm_delete',
          nonce:  upf_rm_config.nonce,
          option_id: upf_rm_config.option_id,
          ids:    [id]
        }, function(res) {
          if ( res.success ) {
            refreshList();
          } else {
            alert(res.data.message);
          }
        });
      });

      // Bulk delete
      $container.on('click', '.upf-rm-bulk-delete', function(e) {
        e.preventDefault();
        var ids = [];
        $listBody.find('.upf-rm-helper-cb input:checked').each(function() {
          ids.push($(this).closest('.upf-rm-item').data('id'));
        });
        if ( ! ids.length ) { return; }
        if ( ! confirm(upfRmL10n.confirmBulkDelete) ) { return; }

        $.post(upf_rm_config.ajax_url, {
          action: 'upf_rm_delete',
          nonce:  upf_rm_config.nonce,
          option_id: upf_rm_config.option_id,
          ids:    ids
        }, function(res) {
          if ( res.success ) {
            refreshList();
            $container.find('.upf-rm-bulk-delete').hide();
          } else {
            alert(res.data.message);
          }
        });
      });

      // Individual checkbox — reveal bulk delete when any checked
      $container.on('change', '.upf-rm-helper-cb input', syncBulkState);

      // ── Search ────────────────────────────────────────────────
      // Filters as you type. The trailing button clears the field, and only
      // appears while there is something to clear.
      var searchTimer = null;

      function syncSearchState() {
        $container.find('.upf-rm-search-box')
          .toggleClass('has-value', ($search.val() || '') !== '');
      }

      function runSearch() {
        $container.find('.upf-rm-current-page').val(1);
        refreshList();
      }

      syncSearchState();

      $container.on('input', '.upf-rm-search', function() {
        syncSearchState();
        clearTimeout(searchTimer);
        searchTimer = setTimeout(runSearch, 350);
      });

      $container.on('keydown', '.upf-rm-search', function(e) {
        // Enter searches immediately rather than waiting out the debounce;
        // Escape clears, matching how search fields behave elsewhere.
        if ( e.which === 13 ) {
          e.preventDefault();
          clearTimeout(searchTimer);
          runSearch();
        } else if ( e.which === 27 && ($search.val() || '') !== '' ) {
          e.preventDefault();
          $search.val('');
          syncSearchState();
          clearTimeout(searchTimer);
          runSearch();
        }
      });

      $container.on('click', '.upf-rm-search-btn', function(e) {
        e.preventDefault();
        $search.val('').focus();
        syncSearchState();
        clearTimeout(searchTimer);
        runSearch();
      });

      // Pagination
      $container.on('click', '.upf-rm-page-prev', function(e) {
        e.preventDefault();
        var curr = parseInt($container.find('.upf-rm-current-page').val()) || 1;
        if ( curr > 1 ) {
          $container.find('.upf-rm-current-page').val(curr - 1);
          refreshList();
        }
      });
      $container.on('click', '.upf-rm-page-next', function(e) {
        e.preventDefault();
        var curr = parseInt($container.find('.upf-rm-current-page').val()) || 1;
        $container.find('.upf-rm-current-page').val(curr + 1);
        refreshList();
      });
      $container.on('click', '.upf-rm-page-first', function(e) {
        e.preventDefault();
        $container.find('.upf-rm-current-page').val(1);
        refreshList();
      });
      $container.on('click', '.upf-rm-page-last', function(e) {
        e.preventDefault();
        var $total = $container.find('.upf-rm-pagination-list .page-item').not('.first, .prev, .next, .last, .disabled').last().find('.upf-rm-page-num');
        var lastPage = parseInt($total.data('page')) || 1;
        $container.find('.upf-rm-current-page').val(lastPage);
        refreshList();
      });
      $container.on('click', '.upf-rm-page-num', function(e) {
        e.preventDefault();
        var page = parseInt($(this).data('page')) || 1;
        $container.find('.upf-rm-current-page').val(page);
        refreshList();
      });

    });
  };

  $(document).on('upf-reload-script', function( event, $wrapper ) {

    $( $wrapper ).children('.upf-field-group_extend').upf_field_group_extend();
    $( $wrapper ).children('.upf-field-form_builder').upf_field_form_builder();
    $( $wrapper ).find('.upf-rm-container').upf_field_resource_manager();

  });

})( jQuery, window, document );
