<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Pro Lock Class
 *
 * Renders a field as a read-only "locked" teaser: the ordinary control is drawn
 * so the visitor can see the shape of the feature, but it is inert, unsaveable,
 * badged, and linked to an upgrade page.
 *
 * A locked field is inert by construction rather than by policy. `neutralize()`
 * removes the field's `id`, and every save, reset, sanitize and default-seeding
 * path in the framework is guarded by `! empty( $field['id'] )` — so a locked
 * field cannot reach the database even if the markup were tampered with. The
 * control is additionally wrapped in a `<fieldset disabled>`, which the HTML
 * specification defines as disabling every descendant control and excluding it
 * from form submission.
 *
 * The framework supplies the capability and no vendor content. Host plugins set
 * the badge label, tooltip and upgrade URL once through the
 * `upf_pro_lock_defaults` filter.
 *
 * @since 2.3.0
 * @version 2.3.0
 *
 */
if ( ! class_exists( 'UPF_Pro_Lock' ) ) {
  class UPF_Pro_Lock {

    /**
     * Form control name given to every locked field.
     *
     * It sits outside the options namespace that `set_options()` reads
     * (`$_POST[$unique]`), so a submitted value would be ignored even if a
     * browser somehow sent one from inside a disabled fieldset.
     */
    const NOOP_NAME = 'upf-pro-lock-noop';

    /**
     * Resolved defaults, memoized per request.
     *
     * @var array|null
     */
    private static $defaults = null;

    /**
     * How deep inside a locked container the renderer currently is.
     *
     * A container field renders its own children by calling UPF::field()
     * again, and those children never carried `pro` — so nothing neutralized
     * them and they came out with real names inside the options namespace.
     * They were still unsubmittable, being inside a disabled fieldset, and
     * still unreadable, having no id, but "no saveable name exists anywhere
     * in a locked row" is a much easier property to keep true than "three
     * separate mechanisms each happen to hold".
     *
     * @var int
     */
    private static $depth = 0;

    /**
     * Counter that gives every locked field its own control name.
     *
     * A single shared name made every radio on the screen one group, so a
     * locked button set or image select lost its selection to the next one
     * rendered after it. Each name stays under NOOP_NAME, outside the options
     * namespace, so none of them can be read on save.
     *
     * @var int
     */
    private static $sequence = 0;

    // Entering and leaving a locked container's subtree.
    public static function enter() {
      self::$depth++;
    }

    public static function leave() {
      self::$depth = max( 0, self::$depth - 1 );
    }

    // Is the renderer currently inside a locked container?
    public static function inside() {
      return self::$depth > 0;
    }

    /**
     * Field keys that must not survive on a locked field.
     *
     * `id` is what makes a field saveable; the rest are what would give it a
     * meaningful stored or submitted value.
     *
     * @var array
     */
    private static $stripped_keys = array(
      'default',
      'value',
      'sanitize',
      'validate',
      'settings',
    );

    /**
     * Render-only value for a locked field.
     *
     * `default` and `value` are stripped, which is what keeps a locked field
     * out of the database — but it also leaves a repeater, a sorter or an
     * accordion rendering as an empty shell, which previews nothing.
     * `preview_value` fills that gap: it is read at render time and never
     * written anywhere, because a field with no `id` has nowhere to be
     * written to.
     *
     * Named `preview_value` rather than `preview` on purpose: `preview` is
     * already a field option in typography, background, icon, upload and
     * media, where it toggles their own live preview. Reusing the name would
     * have had neutralize() strip a setting those fields depend on.
     *
     * @param array $field Field arguments, before neutralize().
     * @return mixed
     */
    public static function preview_value( $field = array() ) {
      return ( isset( $field['preview_value'] ) ) ? $field['preview_value'] : '';
    }

    // Badge label, tooltip and upgrade URL, as configured by the host plugin.
    public static function defaults() {

      if ( self::$defaults !== null ) {
        return self::$defaults;
      }

      self::$defaults = wp_parse_args( (array) apply_filters( 'upf_pro_lock_defaults', array() ), array(
        'label'   => esc_html__( 'Pro', 'upf' ),
        'tooltip' => '',
        'cta'     => esc_html__( 'Unlock with Pro', 'upf' ),
        'url'     => '',
      ) );

      return self::$defaults;

    }

    /**
     * Read the lock configuration off a field.
     *
     * @param array $field Field arguments.
     * @return array|false Lock configuration, or false when the field is not locked.
     */
    public static function resolve( $field = array() ) {

      if ( empty( $field['pro'] ) ) {
        return false;
      }

      $lock = ( is_array( $field['pro'] ) ) ? $field['pro'] : array();

      return wp_parse_args( $lock, self::defaults() );

    }

    /**
     * Strip everything that would let a locked field be stored or submitted.
     *
     * @param array $field Field arguments.
     * @return array
     */
    public static function neutralize( $field = array() ) {

      foreach ( self::$stripped_keys as $key ) {
        unset( $field[ $key ] );
      }

      unset( $field['preview_value'] );

      // Emptied rather than removed. Every save, reset, sanitize and
      // default-seeding path guards on `! empty( $field['id'] )`, so an empty
      // string is just as invisible to all of them as a missing key — but
      // several field classes read `$this->field['id']` without checking it
      // exists, and removing the key made the container fields (sorter,
      // repeater, accordion) emit "Undefined array key" warnings all over a
      // WP_DEBUG settings screen. This keeps the guarantee and the quiet.
      $field['id'] = '';

      $field['name'] = self::NOOP_NAME .'['. ( ++self::$sequence ) .']';

      $attributes = ( ! empty( $field['attributes'] ) && is_array( $field['attributes'] ) ) ? $field['attributes'] : array();

      $field['attributes'] = array_merge( $attributes, array(
        'disabled'    => 'only-key',
        'tabindex'    => '-1',
        'aria-hidden' => 'true',
      ) );

      return $field;

    }

    // The "PRO" pill shown beside a locked field's title.
    public static function badge( $lock = array() ) {

      $label = ( ! empty( $lock['label'] ) ) ? $lock['label'] : self::defaults()['label'];

      return '<span class="upf-pro-lock-badge">'. self::lock_icon() .'<span class="upf-pro-lock-badge__label">'. esc_html( $label ) .'</span></span>';

    }

    /**
     * The pill shown on a wholly-Pro section, in the nav and the section title.
     *
     * @param string|array $badge Badge label, or a lock configuration array.
     * @return string
     */
    public static function section_badge( $badge = '' ) {

      if ( empty( $badge ) ) {
        return '';
      }

      $label = ( is_array( $badge ) && ! empty( $badge['label'] ) ) ? $badge['label'] : $badge;

      if ( ! is_string( $label ) || $label === '' ) {
        return '';
      }

      // The label is wrapped so the navigation can drop to the padlock alone.
      // A tab strip is a dense list of short words; repeating "Pro" down the
      // side of it competes with the tab titles for the same glance, and the
      // padlock already carries the whole message. The label is kept in the
      // markup rather than omitted so the section heading and assistive
      // technology still get the word.
      $output  = '<span class="upf-pro-lock-badge upf-pro-lock-badge-section">';
      $output .= self::lock_icon();
      $output .= '<span class="upf-pro-lock-badge__label">'. esc_html( $label ) .'</span>';
      $output .= '</span>';

      return $output;

    }

    /**
     * Open the locked control: a wrapper plus the disabled fieldset.
     *
     * @param array $lock Lock configuration.
     * @return string
     */
    public static function before_control( $lock = array() ) {

      // Three overlapping guards, because they cover different things.
      //
      // `disabled` disables every descendant *form control* and excludes it
      // from submission — but a field's buttons are often anchors, and a
      // slider's handle is a plain div, and neither is a form control.
      // `inert` covers those: it removes the whole subtree from pointer,
      // keyboard and assistive-technology reach. `pointer-events: none` in
      // the stylesheet is the fallback for browsers without `inert`, and
      // `aria-hidden` the fallback for their screen readers.
      $output  = '<div class="upf-pro-lock">';
      $output .= '<fieldset class="upf-pro-lock__control" disabled inert aria-hidden="true">';

      return $output;

    }

    /**
     * Close the locked control and emit the call to action.
     *
     * @param array $lock Lock configuration.
     * @return string
     */
    public static function after_control( $lock = array() ) {

      $lock    = wp_parse_args( (array) $lock, self::defaults() );
      $tooltip = ( ! empty( $lock['tooltip'] ) ) ? $lock['tooltip'] : '';
      $cta     = ( ! empty( $lock['cta'] ) ) ? $lock['cta'] : '';
      $url     = ( ! empty( $lock['url'] ) ) ? $lock['url'] : '';

      // The tooltip used to be its own floating bubble above the row. It said
      // the same thing the field's own description already says, and it
      // arrived on top of the call to action rather than beside it, so it is
      // gone. The copy is not wasted: it extends the link's accessible name,
      // which is the one place it added something the description did not.
      //
      // The visible label comes first, because WCAG 2.5.3 (Label in Name)
      // requires the accessible name to contain the visible text.
      $label = ( '' !== $tooltip ) ? $cta .' — '. $tooltip : $cta;

      $output = '</fieldset>';

      $output .= '<div class="upf-pro-lock__veil" aria-hidden="true"></div>';

      if ( ! empty( $url ) ) {

        $output .= '<a class="upf-pro-lock__cta" href="'. esc_url( $url ) .'" target="_blank" rel="noopener noreferrer" aria-label="'. esc_attr( $label ) .'">';
        $output .= self::lock_icon();
        $output .= '<span class="upf-pro-lock__cta-text">'. esc_html( $cta ) .'</span>';
        $output .= '</a>';

      } else {

        $output .= '<span class="upf-pro-lock__cta upf-pro-lock__cta-static">';
        $output .= self::lock_icon();
        $output .= '<span class="upf-pro-lock__cta-text">'. esc_html( $cta ) .'</span>';
        $output .= '</span>';

      }

      $output .= '</div>';

      return $output;

    }

    // Inline padlock, so the badge does not depend on an icon font being loaded.
    public static function lock_icon() {

      return '<svg class="upf-pro-lock-icon" width="10" height="12" viewBox="0 0 10 12" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path d="M5 0a3 3 0 0 0-3 3v1.2h1.8V3a1.2 1.2 0 0 1 2.4 0v1.2H8V3a3 3 0 0 0-3-3Z" fill="currentColor"/><path d="M1.2 4.8h7.6c.44 0 .8.36.8.8v5.6c0 .44-.36.8-.8.8H1.2a.8.8 0 0 1-.8-.8V5.6c0-.44.36-.8.8-.8Z" fill="currentColor"/></svg>';

    }

  }

}
