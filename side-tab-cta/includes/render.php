<?php
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

function css_files( $preset ) {
    return array( 'rail.css', 'presets/' . $preset . '.css', 'overrides.css' );
}

/** Isolate preset paint from the host while keeping explicitly authored CSS keyframes native. */
function palette_boundary_css( $css ) {
    $animated = DesignStylesheet::keyframe_properties( $css );
    $edges = array( 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color' );
    $shorthands = array( 'background' => array( 'background-color', 'background-image' ), 'border' => $edges,
        'border-color' => $edges, 'outline' => array( 'outline-color' ), 'text-decoration' => array( 'text-decoration-color' ) );
    foreach ( $edges as $edge ) {
        $shorthands[ substr( $edge, 0, -6 ) ] = array( $edge );
    }
    foreach ( array_intersect_key( $shorthands, $animated ) as $longhands ) {
        $animated += array_fill_keys( $longhands, true );
    }
    $channels = array(
        '.stcta[data-stcta-dom], .stcta[data-stcta-dom] .stcta__button, .stcta[data-stcta-dom] .stcta__button *, .stcta[data-stcta-dom] ::before, .stcta[data-stcta-dom] ::after' =>
            array_merge( $edges, array( 'color', '-webkit-text-fill-color', 'background-color', 'background-image',
                'outline-color', 'text-decoration-color', 'text-shadow', 'box-shadow' ) ),
        '.stcta[data-stcta-dom] .stcta__icon svg, .stcta[data-stcta-dom] .stcta__icon svg *' =>
            array( 'fill', 'stroke' ),
    );
    $protected = '';
    $native = '';
    foreach ( $channels as $selector => $properties ) {
        $locked = '';
        $tweened = '';
        foreach ( $properties as $property ) {
            if ( isset( $animated[ $property ] ) || isset( $animated['all'] ) ) {
                // CSS animations outrank normal declarations, but not important declarations.
                $tweened .= $property . ':revert-layer;';
            } else {
                $locked .= $property . ':revert-layer!important;';
            }
        }
        if ( '' !== $locked ) {
            $protected .= $selector . '{' . $locked . "}\n";
        }
        if ( '' !== $tweened ) {
            $native .= $selector . '{' . $tweened . "}\n";
        }
    }
    return "@layer stcta-site-boundary {\n" . $protected . "}\n" . $native;
}

function preset_width_css( $preset ) {
    $widths = preset_widths();
    if ( ! isset( $widths[ $preset ] ) ) {
        return '';
    }
    $width = $widths[ $preset ];
    $selector = ':where(.stcta--' . $preset . ')';
    $rule = $selector . ' { --stcta-preset-width: ' . $width['width'] . 'px; }';
    foreach ( $width['at'] ?? array() as $media => $pixels ) {
        $rule .= "\n@media " . $media . ' { ' . $selector . ' { --stcta-preset-width: ' . $pixels . 'px; } }';
    }
    return "@layer stcta-design {\n" . $rule . "\n}\n";
}

function rail_design_css( $preset, $css ) {
    $design = '' === $css ? '' : "@layer stcta-design {\n" . $css . "\n}\n";
    return preset_width_css( $preset ) . $design . palette_boundary_css( $css );
}

function has_animation( $settings ) {
    foreach ( $settings['buttons'] as $button ) {
        if ( 'lottie' === $button['icon']['type'] ) {
            return true;
        }
    }
    return false;
}

function builtin_icon( $name, $preset ) {
    $name = in_array( $name, array( 'pricing', 'contact', 'trial' ), true ) ? $name : 'contact';
    $prefix = '';
    if ( 'edge-type' === $preset ) {
        $prefix = 'wire-';
    } elseif ( in_array( $preset, array( 'red-rail', 'graphite-dock', 'pull-tab', 'pearl-capsule' ), true ) ) {
        $prefix = 'classic-';
    }
    $file = __DIR__ . '/../assets/icons/' . $prefix . $name . '.svg';
    return file_get_contents( $file ); // Local, bundled static markup only.
}

function icon_markup( $icon, $preset ) {
    $fallback = builtin_icon( $icon['name'], $preset );
    if ( 'builtin' === $icon['type'] ) {
        return $fallback;
    }
    if ( 'image' === $icon['type'] ) {
        return '<img src="' . esc_url( $icon['url'] ) . '" alt="" decoding="async">';
    }
    return $fallback . '<dotlottie-wc data-src="' . esc_url( $icon['url'] ) . '" loop aria-hidden="true"></dotlottie-wc>';
}

function style_attributes( $style, $details = array() ) {
    $vars = array();
    $attributes = '';
    $fields = style_fields() + $details;
    foreach ( $style as $key => $value ) {
        $decl = $fields[ $key ];
        if ( 'font' === $decl[1] && 0 === strpos( $value, 'gf:' ) ) {
            $value = '"' . substr( $value, 3 ) . '", sans-serif';
        }
        if ( 'select' === $decl[1] ) {
            $attributes .= ' data-' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
            continue;
        }
        $unit = $decl[5] ?? ( 'number' === $decl[1] ? 'px' : '' );
        $vars[] = '--stcta-' . $key . ':' . $value . $unit;
    }
    return 'data-style="' . esc_attr( implode( ' ', array_keys( $style ) ) ) . '" style="' . esc_attr( implode( ';', $vars ) ) . '"' . $attributes;
}

function rail( $settings, $lang, $preview = false, &$report = array() ) {
    if ( ! $preview && excluded_page( $settings ) ) { return ''; }
    $rows = array();
    foreach ( $settings['buttons'] as $button ) {
        $row = resolve_button( $button, $settings, $lang );
        $report[] = $row;
        if ( $preview || $row['url'] ) {
            $rows[] = $row;
        }
    }
    if ( ! $rows ) {
        return '';
    }
    // Fix placement for a long rail. Keeping the rail content scrollable also allows keyboard access to the last item.
    ob_start();
    ?>
<nav class="stcta stcta--<?php echo esc_attr( $settings['preset'] ); ?>" data-stcta-dom="1" data-stcta-entry="static" data-stcta-language="<?php echo esc_attr( $lang ); ?>" <?php echo style_attributes( $settings['style'] ); ?> aria-label="<?php esc_attr_e( 'Quick actions', 'side-tab-cta' ); ?>">
<?php foreach ( $rows as $row ) : ?>
  <a class="stcta__button" data-action="<?php echo esc_attr( $row['id'] ); ?>"<?php if ( $row['style'] ) { echo ' ' . style_attributes( $row['style'], preset_detail_fields( $settings['preset'] ) ); } ?> <?php if ( $row['url'] ) : ?>href="<?php echo esc_url( $row['url'] ); ?>"<?php else : ?>aria-disabled="true" tabindex="0"<?php endif; ?> aria-label="<?php echo esc_attr( $row['label'] ); ?>"<?php if ( '' !== $row['tracking_name'] ) : ?> data-stcta-tracking="<?php echo esc_attr( $row['tracking_name'] ); ?>"<?php endif; ?>>
    <span class="stcta__icon" aria-hidden="true"><?php echo icon_markup( $row['icon'], $settings['preset'] ); ?></span>
    <span class="stcta__copy"><span class="stcta__label"><?php echo esc_html( $row['label'] ); ?></span><span class="stcta__description"><?php echo esc_html( $row['description'] ); ?></span></span>
    <span class="stcta__arrow" aria-hidden="true"></span>
  </a>
<?php endforeach; ?>
</nav>
    <?php
    return trim( ob_get_clean() );
}

