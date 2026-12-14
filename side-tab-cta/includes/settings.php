<?php
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

function presets() {
    return array(
        'border-extension' => '00 邊框延伸',
        'red-rail' => '01 品牌紅色直列', 'outline-slide' => '02 紅軌展開工具列',
        'graphite-dock' => '03 深色工具列', 'pull-tab' => '04 光學取景框',
        'edge-type' => '05 線框投影', 'pearl-capsule' => '06 工控按鍵',
    );
}

/** Width baselines and media shared by rendering, hints and export; content marks intrinsic sizing. */
function preset_widths() {
    $narrow = '(max-width: 640px)';
    return array(
        'border-extension' => array( 'width' => 52, 'at' => array(
            '(min-width: 1025px) and (hover: hover) and (pointer: fine)' => 58, $narrow => 38,
        ), 'content' => '(min-width: 641px)' ),
        'red-rail'      => array( 'width' => 102, 'at' => array( $narrow => 78 ) ),
        'outline-slide' => array( 'width' => 77 ),
        'graphite-dock' => array( 'width' => 198, 'at' => array( $narrow => 153 ) ),
        'pull-tab'      => array( 'width' => 48, 'at' => array( '(max-width: 480px), (hover: none), (pointer: coarse)' => 66 ) ),
        'edge-type'     => array( 'width' => 64 ),
        'pearl-capsule' => array( 'width' => 66 ),
    );
}

function style_fields() {
    // Numeric fields use px unless a CSS unit is supplied after the placeholder.
    return array(
        'background' => array( '按鈕底色', 'color' ),
        'foreground' => array( '文字與圖示顏色', 'color' ),
        'hover'      => array( '滑入底色', 'color' ),
        'fontFamily' => array( '基礎字型', 'font' ),
        'labelFontFamily' => array( '按鈕名稱字型', 'font' ),
        'labelColor' => array( '按鈕名稱文字色', 'color' ),
        'labelFontSize' => array( '按鈕名稱字級（px）', 'number', 9, 36, 14 ),
        'labelFontWeight' => array( '按鈕名稱字重', 'number', 1, 1000, 600, '' ),
        'descriptionFontFamily' => array( '展開文案字型', 'font' ),
        'descriptionColor' => array( '展開文案文字色', 'color' ),
        'descriptionFontSize' => array( '展開文案字級（px）', 'number', 9, 36, 14 ),
        'descriptionFontWeight' => array( '展開文案字重', 'number', 1, 1000, 500, '' ),
        'buttonWidth' => array( '收合工具列寬度（px）', 'number', 32, 480 ),
        'buttonHeight' => array( '按鈕最小高度（px）', 'number', 24, 240 ),
        'buttonGap' => array( '按鈕之間的間距（px）', 'number', 0, 64 ),
        'contentGap' => array( '圖示與文字間距（px）', 'number', 0, 64 ),
        'iconSize'   => array( '圖示大小（px）', 'number', 12, 64 ),
        'offset'     => array( '右邊距（px）', 'number', 0, 160 ),
        'position'   => array( '垂直位置（%）', 'number', 10, 90, null, '%' ),
        'radius'     => array( '外側圓角（px）', 'number', 0, 40 ),
    );
}

function button_style_fields() {
    return array_diff_key( style_fields(), array_flip( array( 'fontFamily', 'buttonWidth', 'buttonGap', 'offset', 'position', 'radius' ) ) );
}

function preset_detail_fields( $preset ) {
    $fields = array(
        'outline-slide' => array( 'focusColor' => array( '鍵盤焦點底色', 'color' ) ),
        'graphite-dock' => array( 'detailColor' => array( '說明文字與箭頭色', 'color' ) ),
        'pull-tab' => array( 'edgeColor' => array( '右側邊線色', 'color' ) ),
        'edge-type' => array( 'edgeColor' => array( '左側內嵌線色', 'color' ) ),
        'pearl-capsule' => array(
            'finish' => array( '鍵面材質', 'select', array( 'enamel' => '烤漆金屬' ) ),
            'lampColor' => array( '亮燈顏色', 'color' ),
        ),
    );
    return $fields[ $preset ] ?? array();
}

function example_preset_styles() {
    $layers = array(
        'border-extension' => array( 'background' => '#e6002d', 'foreground' => '#fffdfc', 'hover' => '#ff2d4f', 'labelColor' => '#ffffff' ),
        'red-rail'      => array( 'background' => '#c90028', 'hover' => '#ac0023' ),
        'outline-slide' => array( 'background' => '#c90028', 'hover' => '#bd0026', 'focusColor' => '#e6002d' ),
        'graphite-dock' => array( 'background' => '#e6002d', 'hover' => '#bd0026', 'detailColor' => '#ffffff' ),
        'pull-tab'      => array( 'edgeColor' => '#ff4a59' ),
        'edge-type'     => array( 'edgeColor' => '#a90630' ),
        'pearl-capsule' => array( 'background' => '#d51b45', 'foreground' => '#ffffff', 'finish' => 'enamel', 'lampColor' => '#ffffff' ),
    );
    foreach ( $layers as &$layer ) { ksort( $layer, SORT_STRING ); }
    unset( $layer );
    ksort( $layers, SORT_STRING );
    return $layers;
}

function valid_button_id( $id ) {
    return is_string( $id ) && preg_match( '/^[a-z][a-z0-9_-]{0,79}$/D', $id );
}

function design_name( $name ) {
    require_value( is_string( $name ), '請輸入樣版名稱。' );
    $name = trim( $name );
    require_value( preg_match( '/^[^\p{C}\r\n]{1,48}$/uD', $name ) && preg_match( '/[^\s.<>:"\/\\\\|?*-]/u', $name ), '請輸入 1–48 個字的樣版名稱，並包含可用於檔名的文字。' );
    return $name;
}

function entry_defaults() {
    return array( 'mode' => 'direct', 'frequency' => 'page' );
}

const ENTRY_CONDITION_LIMIT = 8;

function clean_entry_condition( $input ) {
    require_value( is_array( $input ) && in_array( $input['type'] ?? null, array( 'load', 'delay', 'scroll', 'section' ), true ), '請選擇有效的進場條件。' );
    require_value( ! array_diff( array_keys( $input ), array( 'type', 'seconds', 'percent', 'anchor' ) ), '進場條件包含不支援的欄位，不能使用巢狀群組。' );
    $condition = array( 'type' => $input['type'] );
    if ( 'delay' === $condition['type'] ) {
        $value = $input['seconds'] ?? null;
        require_value( ( is_int( $value ) || is_float( $value ) ) && is_finite( (float) $value ) && $value >= 0 && $value <= 60, '進場延遲請填寫 0 至 60 秒。' );
        $condition['seconds'] = $value;
    } elseif ( 'scroll' === $condition['type'] ) {
        $value = $input['percent'] ?? null;
        require_value( is_int( $value ) && $value >= 1 && $value <= 100, '捲動比例請填寫 1 至 100 的整數。' );
        $condition['percent'] = $value;
    } elseif ( 'section' === $condition['type'] ) {
        $id = $input['anchor'] ?? null;
        require_value( is_string( $id ), '請填寫區塊的 HTML 錨點。' );
        $id = preg_replace( '/^#/', '', trim( $id ) );
        require_value( preg_match( '/^[^\s\p{C}<>"]{1,128}$/uD', $id ), '請填寫有效的 HTML 錨點，例如 hero。' );
        $condition['anchor'] = $id;
    }
    return $condition;
}

function clean_entry( $input ) {
    require_value( is_array( $input ) && in_array( $input['mode'] ?? null, array( 'direct', 'immediate', 'rules' ), true )
        && in_array( $input['frequency'] ?? null, array( 'page', 'session' ), true ), '請選擇有效的進場時機與播放頻率。' );
    $entry = array( 'mode' => $input['mode'], 'frequency' => $input['frequency'] );
    if ( 'rules' === $entry['mode'] ) {
        require_value( in_array( $input['operator'] ?? null, array( 'any', 'all' ), true ), '請選擇符合任一條件或符合全部條件。' );
        $conditions = $input['conditions'] ?? null;
        require_value( is_array( $conditions ) && array_values( $conditions ) === $conditions
            && count( $conditions ) >= 1 && count( $conditions ) <= ENTRY_CONDITION_LIMIT, '進場條件必須是 1 至 8 項的有順序清單。' );
        $entry['operator'] = $input['operator'];
        $entry['conditions'] = array_map( __NAMESPACE__ . '\\clean_entry_condition', $conditions );
    }
    return $entry;
}

const VISIBILITY_PAGE_LIMIT = 50;
const VISIBILITY_SELECTOR_LIMIT = 16;

function visibility_defaults() {
    return array( 'excluded_pages' => array(), 'excluded_selectors' => array(), 'hide_on_scroll_up' => false );
}

function clean_visibility( $input ) {
    require_value( is_array( $input ), '不顯示規則格式不正確。' );
    $out = visibility_defaults();
    if ( array_key_exists( 'hide_on_scroll_up', $input ) ) {
        require_value( is_bool( $input['hide_on_scroll_up'] ), '上捲收起、下捲顯示必須是布林值。' );
        $out['hide_on_scroll_up'] = $input['hide_on_scroll_up'];
    }
    foreach ( array( 'excluded_pages' => VISIBILITY_PAGE_LIMIT, 'excluded_selectors' => VISIBILITY_SELECTOR_LIMIT ) as $key => $limit ) {
        $items = $input[ $key ] ?? null;
        require_value( is_array( $items ) && array_values( $items ) === $items && count( $items ) <= $limit,
            '不顯示的頁面或區塊必須是有順序的清單，頁面最多 50 項、區塊最多 16 項。' );
        foreach ( $items as $item ) {
            if ( 'excluded_pages' === $key ) {
                require_value( is_int( $item ) && $item > 0, '請選擇有效的不顯示頁面。' );
            } else {
                require_value( is_string( $item ), '不顯示區塊請填寫 CSS ID 或 class。' );
                $item = trim( $item );
                require_value( preg_match( '/^[.#][a-zA-Z_][a-zA-Z0-9_-]{0,127}$/D', $item ),
                    '不顯示區塊請填寫單一 CSS ID 或 class，例如 #hero 或 .hero-banner。' );
            }
            if ( ! in_array( $item, $out[ $key ], true ) ) { $out[ $key ][] = $item; }
        }
    }
    return $out;
}

function empty_settings() {
    return array( 'schema' => 10, 'enabled' => false, 'preset' => 'outline-slide',
        'style' => array(), 'custom_css' => '', 'buttons' => array(), 'fallbacks' => array(), 'entry' => entry_defaults(),
        'visibility' => visibility_defaults() );
}

function defaults() {
    $settings = empty_settings();
    $primary = primary_lang();
    $copy = site_example_copy();
    $main_copy = $copy[ $primary ] ?? EXAMPLE_COPY['en'];
    unset( $copy[ $primary ] );
    foreach ( $main_copy as $example => list( $label, $description ) ) {
        $used_ids = array_column( $settings['buttons'], 'id' );
        do {
            $id = 'b' . bin2hex( random_bytes( 4 ) );
        } while ( in_array( $id, $used_ids, true ) );
        $target = array( 'type' => 'none' );
        $translations = array();
        foreach ( $copy as $slug => $examples ) {
            list( $name, $detail ) = $examples[ $example ];
            $translations[ $slug ] = array( 'label' => $name, 'description' => $detail, 'target' => $target );
        }
        $settings['buttons'][] = array( 'id' => $id, 'label' => $label, 'description' => $description,
            'icon' => array( 'type' => 'builtin', 'name' => $example, 'url' => '' ),
            'style' => array(), 'preset_styles' => 'trial' === $example ? example_preset_styles() : array(),
            'target' => $target, 'translations' => $translations, 'example_key' => $example );
    }
    return $settings;
}

function legacy_rule_slots() {
    return array(
        'rail' => array( '整組工具列', '' ),
        'button' => array( '按鈕', ' .stcta__button' ),
        'hover' => array( '滑入或聚焦', ' .stcta__button:is(:hover,:focus-visible)' ),
        'icon' => array( '圖示', ' .stcta__button .stcta__icon' ),
        'label' => array( '收合名稱', ' .stcta__button .stcta__label' ),
        'description' => array( '展開文案', ' .stcta__button .stcta__description' ),
        'arrow' => array( '箭頭', ' .stcta__button .stcta__arrow' ),
    );
}

function upgrade_component_rules( $settings ) {
    if ( 1 === $settings['schema'] && array_key_exists( 'fontSize', $settings['style'] ) ) {
        $size = $settings['style']['fontSize'];
        $settings['style'] += array( 'labelFontSize' => $size, 'descriptionFontSize' => $size );
        unset( $settings['style']['fontSize'] );
        ksort( $settings['style'], SORT_STRING );
    }
    $rules = $settings['rules'] ?? array();
    require_value( is_array( $rules ), '舊版元件樣式格式不正確。' );
    $blocks = array();
    foreach ( $rules as $key => $declarations ) {
        $slot = legacy_rule_slots()[ $key ] ?? null;
        require_value( $slot && is_string( $declarations ) && ! preg_match( '~[<>{}@\\\\\\\\]|/\\*|url\\s*\\(~i', $declarations ), '舊版元件 CSS 宣告無效。' );
        if ( '' !== trim( $declarations ) ) {
            // Match the old specificity without tying the rule to one preset.
            $blocks[] = 'nav.stcta.stcta[data-stcta-dom="1"]' . $slot[1] . ' { ' . rtrim( $declarations, '; ' ) . '; }';
        }
    }
    unset( $settings['rules'] );
    $settings['custom_css'] = implode( "\n", $blocks );
    $settings['schema'] = 3;
    return $settings;
}

// Older files had one palette for every button. Preserve explicit colors when splitting the roles.
function split_button_colors( $style ) {
    foreach ( array( 'background', 'foreground', 'hover' ) as $key ) {
        if ( array_key_exists( $key, $style ) ) {
            $style[ 'featured' . ucfirst( $key ) ] = $style[ $key ];
        }
    }
    ksort( $style, SORT_STRING );
    return $style;
}

function migrate_role_palette( &$shared, $ids, $selected ) {
    $styles = array();
    foreach ( array( 'background', 'foreground', 'hover' ) as $key ) {
        $legacy = 'featured' . ucfirst( $key );
        if ( array_key_exists( $legacy, $shared ) ) {
            require_value( is_string( $shared[ $legacy ] ) && ( '' === $shared[ $legacy ] || preg_match( '/^#[a-f0-9]{6}$/iD', $shared[ $legacy ] ) ), '舊特色按鈕配色格式不正確。' );
        }
        $special = $shared[ $legacy ] ?? '';
        $ordinary = $shared[ $key ] ?? '';
        unset( $shared[ $legacy ] );
        if ( '' === $selected || $ordinary === $special ) {
            continue;
        }
        if ( '' !== $special ) {
            $styles[ $selected ][ $key ] = $special;
        } else {
            // The selected row inherited the preset even if ordinary rows had a color.
            unset( $shared[ $key ] );
            foreach ( $ids as $id ) {
                if ( $id !== $selected ) {
                    $styles[ $id ][ $key ] = $ordinary;
                }
            }
        }
    }
    return $styles;
}

function migrate_role_selectors( $css, $id ) {
    require_value( is_string( $css ), '舊樣式表格式不正確。' );
    // Skip CSS comments and strings, including literal text in generated content.
    $pattern = <<<'REGEX'
~(?:/\*.*?\*/|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')(*SKIP)(*F)|\[\s*data-featured\s*(?:=\s*(?:""|'')\s*)?\]~is
REGEX;
    return preg_replace( $pattern, '[data-action="' . $id . '"]', $css );
}

function upgrade_settings( $settings ) {
    $seed_id = 'trial';
    if ( in_array( $settings['schema'] ?? null, array( 1, 2 ), true ) ) {
        $settings = upgrade_component_rules( $settings );
    }
    if ( 3 === ( $settings['schema'] ?? null ) ) {
        $last = end( $settings['buttons'] );
        $settings['featuredButton'] = $last['id'] ?? '';
        $settings['style'] = split_button_colors( $settings['style'] );
        $settings['schema'] = 4;
    }
    if ( 4 === ( $settings['schema'] ?? null ) ) {
        $id = $settings['featuredButton'] ?? null;
        $ids = array_column( $settings['buttons'], 'id' );
        require_value( '' === $id || ( valid_button_id( $id ) && in_array( $id, $ids, true ) ), '舊特色按鈕 ID 無效。' );
        foreach ( $ids as $key ) {
            require_value( valid_button_id( $key ), '舊按鈕 ID 無效。' );
        }
        $styles = migrate_role_palette( $settings['style'], $ids, $id );
        foreach ( $settings['buttons'] as &$button ) {
            require_value( is_array( $button ) && valid_button_id( $button['id'] ?? null ), '舊按鈕 ID 無效。' );
            $button['style'] = $styles[ $button['id'] ] ?? array();
        }
        unset( $button, $settings['featuredButton'] );
        $settings['custom_css'] = migrate_role_selectors( $settings['custom_css'] ?? null, $id );
        $seed_id = $id;
        $settings['schema'] = 5;
    }
    if ( 5 === ( $settings['schema'] ?? null ) ) {
        require_value( is_array( $settings['buttons'] ?? null ) && is_array( $settings['style'] ?? null ), '按鈕或樣式格式不正確。' );
        foreach ( $settings['buttons'] as &$button ) {
            require_value( is_array( $button ) && valid_button_id( $button['id'] ?? null ) && is_array( $button['style'] ?? null ), '個別按鈕格式不正確。' );
            $button['preset_styles'] = array();
            if ( $seed_id !== $button['id'] ) {
                continue;
            }
            $explicit = $button['style'] + $settings['style'];
            // Existing colors may also drive the theme's interaction and detail colors.
            if ( isset( $explicit['background'] ) ) { $explicit['hover'] = true; }
            if ( isset( $explicit['hover'] ) ) { $explicit['focusColor'] = true; }
            if ( isset( $explicit['foreground'] ) ) { $explicit['detailColor'] = true; }
            foreach ( example_preset_styles() as $preset => $layer ) {
                $button['preset_styles'][ $preset ] = array_diff_key( $layer, $explicit );
            }
        }
        unset( $button );
        $settings['schema'] = 6;
        return clean_settings( $settings );
    }
    if ( isset( $settings['custom_css'] ) ) {
        $settings['custom_css'] = remove_generated_decoration( $settings['custom_css'] );
    }
    if ( 6 === ( $settings['schema'] ?? null ) ) {
        $settings['schema'] = 7; // Existing IDs and their design references remain valid.
    }
    if ( 7 === ( $settings['schema'] ?? null ) ) {
        foreach ( $settings['buttons'] as &$button ) {
            require_value( is_array( $button ), '按鈕資料不正確。' );
            $button['example_key'] = 'legacy';
        }
        unset( $button );
        $settings['schema'] = 8;
    }
    if ( ! array_key_exists( 'entry', $settings ) ) {
        $settings['entry'] = entry_defaults();
    }
    if ( 8 === ( $settings['schema'] ?? null ) ) {
        $entry = $settings['entry'];
        require_value( is_array( $entry ) && in_array( $entry['mode'] ?? null,
            array( 'direct', 'immediate', 'load', 'delay', 'scroll', 'section' ), true ), '舊版進場時機格式不正確。' );
        if ( in_array( $entry['mode'] ?? null, array( 'load', 'delay', 'scroll', 'section' ), true ) ) {
            $condition = clean_entry_condition( array( 'type' => $entry['mode'] ) + array_diff_key( $entry, array_flip( array( 'mode', 'frequency' ) ) ) );
            $entry = array( 'mode' => 'rules', 'frequency' => $entry['frequency'] ?? null,
                'operator' => 'any', 'conditions' => array( $condition ) );
        }
        $settings['entry'] = clean_entry( $entry );
        $settings['schema'] = 9;
    }
    if ( 9 === ( $settings['schema'] ?? null ) ) {
        $settings['visibility'] = visibility_defaults();
        $settings['schema'] = 10;
    }
    // Optional schema 10 field: old sites gain the disabled default in memory only.
    if ( is_array( $settings['visibility'] ?? null ) && ! array_key_exists( 'hide_on_scroll_up', $settings['visibility'] ) ) {
        $settings['visibility']['hide_on_scroll_up'] = false;
    }
    return $settings;
}

function settings( $initialize = false ) {
    $stored = get_option( OPTION, false );
    if ( false !== $stored ) {
        return upgrade_settings( $stored );
    }
    if ( ! $initialize ) {
        return empty_settings();
    }
    $initial = defaults();
    try {
        save_settings( $initial, revision( null ) );
        return $initial;
    } catch ( \RuntimeException $error ) {
        // Concurrent first visits must both edit the IDs that actually won the insert.
        if ( 409 === $error->getCode() ) {
            $raw = stored_option_value();
            if ( null !== $raw ) {
                return upgrade_settings( maybe_unserialize( $raw ) );
            }
        }
        throw $error;
    }
}

function require_value( $condition, $message ) {
    if ( ! $condition ) {
        throw new \InvalidArgumentException( $message );
    }
}

function valid_url( $url ) {
    return is_string( $url ) && ! preg_match( '/[\s<>]/u', $url )
        && preg_match( '~^https?://~i', $url ) && wp_parse_url( $url, PHP_URL_HOST )
        && esc_url_raw( $url, array( 'http', 'https' ) ) === $url;
}

function clean_target( $target ) {
    require_value( is_array( $target ) && isset( $target['type'] ), '目的地格式不正確。' );
    $type = $target['type'];
    if ( in_array( $type, array( 'home', 'none' ), true ) ) {
        return array( 'type' => $type );
    }
    if ( 'url' === $type ) {
        require_value( valid_url( $target['url'] ?? null ), '請填寫完整的 http 或 https 網址。' );
        return array( 'type' => $type, 'url' => $target['url'] );
    }
    require_value( in_array( $type, array( 'page', 'category', 'post_tag' ), true )
        && is_int( $target['id'] ?? null ) && $target['id'] > 0, '請選擇有效的頁面、分類或標籤。' );
    return array( 'type' => $type, 'id' => $target['id'] );
}

function clean_text( $input ) {
    require_value( is_string( $input ), '文字欄位格式不正確。' );
    return sanitize_text_field( $input );
}

function check_lang_key( $key ) {
    require_value( is_string( $key ) && preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9_-]*$/D', $key )
        && ! in_array( $key, array( 'constructor', 'prototype', '__proto__' ), true ), '語系代碼不正確。' );
}

function clean_style( $input, $fields = null ) {
    require_value( is_array( $input ), '外觀欄位格式不正確。' );
    $fields = $fields ?? style_fields();
    $style = array();
    foreach ( $input as $key => $value ) {
        $field = $fields[ $key ] ?? null;
        require_value( $field, '未知的樣式欄位。' );
        if ( 'font' === $field[1] ) {
            $value = clean_font_family( $value );
        } elseif ( 'color' === $field[1] ) {
            require_value( is_string( $value ) && preg_match( '/^#[a-f0-9]{6}$/iD', $value ), '請輸入六位數色碼。' );
        } elseif ( 'select' === $field[1] ) {
            require_value( is_string( $value ) && isset( $field[2][ $value ] ), '樣版材質選項無效。' );
        } else {
            require_value( is_int( $value ) && $value >= $field[2] && $value <= $field[3], '樣式數值超出範圍：' . $field[0] );
        }
        $style[ $key ] = $value;
    }
    ksort( $style, SORT_STRING );
    return $style;
}

function clean_preset_style( $preset, $value ) {
    require_value( isset( presets()[ $preset ] ), '未知的個別按鈕樣版。' );
    return clean_style( $value, button_style_fields() + preset_detail_fields( $preset ) );
}

// Match the decoration inserted by 0.1.22, including backups from a different site.
function remove_generated_decoration( $css ) {
    $heading = '/* 舊設定的個別樣版裝飾 */';
    if ( ! is_string( $css ) || false === strpos( $css, $heading ) ) {
        return $css;
    }

    $pattern = '~^([ \t]*' . preg_quote( $heading, '~' ) . '[ \t]*(?:\r?\n|\z))'
        . '(?:(\.stcta--edge-type \.stcta__button\[data-action="([a-z][a-z0-9_-]{0,79})"\](?s:.*?)^\})(?:\r?\n){0,2})?~m';
    return preg_replace_callback( $pattern, static function ( $match ) {
        if ( isset( $match[2] ) ) {
            // Fingerprint the shipped rules after restoring their ID placeholder and LF endings.
            $rules = str_replace( array( "\r\n", '[data-action="' . $match[3] . '"]' ),
                array( "\n", '[data-action="BUTTON_ID"]' ), $match[2] );
            if ( '11fdd0ed7584a7bbff17866beafb90816dc7b644ccd29d867add8bcc0ee06b02' === hash( 'sha256', $rules ) ) {
                return '';
            }
        }
        // An edited block belongs to the administrator. Remove only its obsolete heading.
        return substr( $match[0], strlen( $match[1] ) );
    }, $css ) ?? $css;
}

function clean_stylesheet( $css ) {
    $result = DesignStylesheet::validate( $css );
    if ( is_wp_error( $result ) ) {
        throw new \InvalidArgumentException( $result->get_error_message() );
    }
    return remove_generated_decoration( $result );
}

function clean_button_icon( $icon ) {
    require_value( is_array( $icon ) && in_array( $icon['type'] ?? null, array( 'builtin', 'image', 'lottie' ), true )
        && in_array( $icon['name'] ?? null, array( 'pricing', 'contact', 'trial' ), true ), '圖示格式不正確。' );
    $url = $icon['url'] ?? '';
    require_value( ( '' === $url && 'builtin' === $icon['type'] ) || valid_url( $url ), '請選擇圖示或輸入完整媒體網址。' );
    return array( 'type' => $icon['type'], 'name' => $icon['name'], 'url' => $url );
}

function clean_settings( $input ) {
    require_value( is_array( $input ) && in_array( $input['schema'] ?? null, array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 ), true ), '不支援此設定格式版本。' );
    $out = empty_settings();
    require_value( is_bool( $input['enabled'] ?? null ) && is_string( $input['preset'] ?? null )
        && isset( presets()[ $input['preset'] ] ), '顯示開關或樣版格式不正確。' );
    $out['enabled'] = $input['enabled'];
    $out['preset'] = $input['preset'];
    if ( isset( $input['design_name'] ) && '' !== $input['design_name'] ) {
        $out['design_name'] = design_name( $input['design_name'] );
    }
    foreach ( array( 'style', 'buttons', 'fallbacks' ) as $key ) {
        require_value( isset( $input[ $key ] ) && is_array( $input[ $key ] ), '缺少有效的欄位：' . $key );
    }
    $input = upgrade_settings( $input );
    $out['entry'] = clean_entry( $input['entry'] );
    $out['visibility'] = clean_visibility( $input['visibility'] ?? null );
    $out['style'] = clean_style( $input['style'] );
    require_value( ! array_key_exists( 'rules', $input ), '請使用 custom_css 欄位。' );
    $out['custom_css'] = clean_stylesheet( $input['custom_css'] ?? null );
    foreach ( $input['fallbacks'] as $lang => $target ) {
        check_lang_key( $lang );
        $out['fallbacks'][ $lang ] = clean_target( $target );
    }
    require_value( array_values( $input['buttons'] ) === $input['buttons'], '按鈕必須是有順序的清單。' );
    $ids = array();
    $out['buttons'] = array();
    foreach ( $input['buttons'] as $row ) {
        require_value( is_array( $row ), '按鈕資料不正確。' );
        $id = $row['id'] ?? null;
        require_value( valid_button_id( $id ) && ! isset( $ids[ $id ] ), '按鈕 ID 無效或重複。' );
        $ids[ $id ] = true;
        $label = clean_text( $row['label'] ?? null );
        require_value( '' !== $label, '每顆按鈕都需要名稱。' );
        $item = array( 'id' => $id, 'label' => $label, 'description' => clean_text( $row['description'] ?? '' ),
            'icon' => clean_button_icon( $row['icon'] ?? null ),
            'style' => clean_style( $row['style'] ?? null, button_style_fields() ),
            'preset_styles' => array(),
            'target' => clean_target( $row['target'] ?? null ), 'translations' => array() );
        if ( array_key_exists( 'example_key', $row ) ) {
            $key = $row['example_key'];
            require_value( is_string( $key ) && ( 'legacy' === $key || isset( EXAMPLE_COPY['en'][ $key ] ) ), '預設文案項目無效。' );
            $item['example_key'] = $key;
        }
        if ( array_key_exists( 'tracking_name', $row ) ) {
            $tracking_name = clean_text( $row['tracking_name'] );
            if ( '' !== $tracking_name ) {
                $item['tracking_name'] = $tracking_name;
            }
        }
        require_value( is_array( $row['preset_styles'] ?? null ), '缺少有效的個別樣版設計。' );
        foreach ( $row['preset_styles'] as $preset => $values ) {
            $layer = clean_preset_style( $preset, $values );
            if ( $layer ) { $item['preset_styles'][ $preset ] = $layer; }
        }
        ksort( $item['preset_styles'], SORT_STRING );
        require_value( is_array( $row['translations'] ?? null ), '按鈕的翻譯格式不正確。' );
        foreach ( $row['translations'] as $lang => $translation ) {
            check_lang_key( $lang );
            require_value( is_array( $translation ), '翻譯格式不正確。' );
            $item['translations'][ $lang ] = array( 'label' => clean_text( $translation['label'] ?? '' ),
                'description' => clean_text( $translation['description'] ?? '' ),
                'target' => clean_target( $translation['target'] ?? array( 'type' => 'none' ) ) );
        }
        ksort( $item['translations'], SORT_STRING );
        $out['buttons'][] = $item;
    }
    require_value( ! array_key_exists( 'featuredButton', $input ), '請使用個別按鈕設計。' );
    // JSON object key order has no meaning. Only the button list has a user-defined order.
    ksort( $out['fallbacks'], SORT_STRING );
    return $out;
}

// Keep empty dictionaries as JSON objects, including after a delete-all edit.
function transport( $settings ) {
    $settings['style'] = (object) $settings['style'];
    $settings['fallbacks'] = (object) $settings['fallbacks'];
    foreach ( $settings['buttons'] as &$button ) {
        $button['style'] = (object) $button['style'];
        $button['preset_styles'] = (object) $button['preset_styles'];
        $button['translations'] = (object) $button['translations'];
    }
    return $settings;
}

function revision( $settings ) {
    return hash( 'sha256', serialize( $settings ) );
}

// Saving must compare the actual option row, including when the option cache is stale.
function stored_option_value( $option = OPTION ) {
    global $wpdb;
    $value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
    if ( '' !== $wpdb->last_error ) {
        throw new \RuntimeException( '無法確認資料庫中的設定，請稍後重試。', 503 );
    }
    return $value;
}

function save_settings( $draft, $expected ) {
    require_value( is_string( $expected ) && preg_match( '/^[a-f0-9]{64}$/D', $expected ), '缺少有效的設定版本，請重新載入。' );
    $raw = stored_option_value();
    $value = maybe_serialize( $draft );
    $conflict = '設定已由其他分頁變更。可先匯出草稿，再重新載入。';
    if ( $raw !== $value ) {
        $current = null === $raw ? null : upgrade_settings( maybe_unserialize( $raw ) );
        if ( $expected !== revision( $current ) ) {
            throw new \RuntimeException( $conflict, 409 );
        }
    }
    write_option_snapshot( OPTION, $raw, $value, $conflict );
    return revision( $draft );
}

function write_option_snapshot( $option, $raw, $value, $conflict ) {
    global $wpdb;
    if ( $raw !== $value ) {
        if ( null === $raw ) {
            $sql = $wpdb->prepare(
                "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_name = option_name",
                $option, $value
            );
        } else {
            $sql = $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s",
                $value, $option, $raw
            );
        }
        $affected = $wpdb->query( $sql );
        if ( false === $affected ) {
            throw new \RuntimeException( '資料庫寫入失敗，草稿仍保留。請稍後重試。', 503 );
        }
        if ( ( null === $raw || 0 === $affected ) && $value !== stored_option_value( $option ) ) {
            throw new \RuntimeException( $conflict, 409 );
        }
    }
    wp_cache_delete( 'alloptions', 'options' );
    wp_cache_delete( 'notoptions', 'options' );
    wp_cache_delete( $option, 'options' );
}

