<?php
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

// Families are chosen by the site administrator. Design files can carry text metrics and colors.
const FONT_KEYS = array( 'fontFamily', 'labelFontFamily', 'descriptionFontFamily' );

function clean_font_family( $value ) {
    require_value( is_string( $value ) && strlen( $value ) <= 320, '字型名稱或字型清單格式無效。' );
    $value = trim( $value );
    if ( 0 === strpos( $value, 'gf:' ) ) {
        $name = trim( substr( $value, 3 ) );
        require_value( preg_match( '/^[\pL\pN][\pL\pM\pN -]{0,99}$/uD', $name ), '請輸入 Google Fonts 的字型名稱。' );
        return 'gf:' . $name;
    }
    foreach ( explode( ',', $value ) as $family ) {
        $family = trim( $family );
        $valid = preg_match( '~^(?:(["\'])([\pL\pN _.-][\pL\pM\pN _.-]*)\1|-?[\pL_][\pL\pM\pN_-]*(?: +-?[\pL_][\pL\pM\pN_-]*)*)$~uD', $family );
        require_value( $valid && ! in_array( strtolower( $family ), array( 'inherit', 'initial', 'unset', 'default', 'revert', 'revert-layer' ), true ), '請輸入字型名稱或以逗號分隔的字型清單。' );
    }
    return $value;
}

function google_font_urls( $settings, $public_lang = null ) {
    $urls = array();
    foreach ( $settings['buttons'] as $button ) {
        $style = array_replace( $settings['style'], button_appearance( $button, $settings['preset'] ) );
        $faces = array();
        foreach ( array( 'label' => 600, 'description' => 500 ) as $role => $default_weight ) {
            $family = $style[ $role . 'FontFamily' ] ?? $style['fontFamily'] ?? '';
            if ( 0 !== strpos( $family, 'gf:' ) ) { continue; }
            $url = 'https://fonts.googleapis.com/css2?family=' . rawurlencode( substr( $family, 3 ) );
            // Keep a regular face available for static families without the selected weight.
            $faces[] = $url . '&display=swap';
            $weight = $style[ $role . 'FontWeight' ] ?? $default_weight;
            if ( 400 !== $weight ) { $faces[] = $url . ':wght@' . $weight . '&display=swap'; }
        }
        if ( $faces && ( null === $public_lang || resolve_button( $button, $settings, $public_lang )['url'] ) ) {
            foreach ( $faces as $url ) { $urls[ $url ] = true; }
        }
    }
    return array_keys( $urls );
}
