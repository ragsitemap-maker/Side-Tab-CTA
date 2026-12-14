<?php
/** Named designs belong to one site. Only the active settings drive the frontend. */
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

const DESIGN_LIBRARY = 'side_tab_cta_design_library';

function design_library_index( $library ) {
    $index = array();
    foreach ( $library as $key => $record ) {
        $index[ $key ] = array( 'name' => $record['name'], 'revision' => revision( $record ) );
    }
    return (object) $index;
}

function local_design_snapshot( $draft ) {
    $preset = $draft['preset'] ?? null;
    require_value( is_string( $preset ) && isset( presets()[ $preset ] ), '未知的設計樣版。' );
    $buttons = array();
    foreach ( $draft['buttons'] as $item ) {
        $id = $item['id'] ?? null;
        require_value( valid_button_id( $id ) && ! isset( $buttons[ $id ] ), '按鈕 ID 無效或重複。' );
        $buttons[ $id ] = array( 'icon' => clean_button_icon( $item['icon'] ?? null ),
            'style' => (object) clean_style( $item['style'] ?? null, button_style_fields() ),
            'layer' => (object) clean_preset_style( $preset, $item['preset_styles'][ $preset ] ?? array() ) );
    }
    return array( 'preset' => $preset, 'style' => (object) clean_style( $draft['style'] ?? null ),
        'buttons' => (object) $buttons, 'custom_css' => clean_stylesheet( $draft['custom_css'] ?? null ) );
}

function library_action( $op, $name, $expected, $draft = null ) {
    $name = design_name( $name );
    $key = named_design_key( $name );
    $raw = stored_option_value( DESIGN_LIBRARY );
    $library = null === $raw ? array() : maybe_unserialize( $raw );
    $old = $library[ $key ] ?? null;
    $conflict = '樣版庫已變更，請重新載入頁面。可先匯出目前的設計。';
    if ( 'library_load' === $op ) {
        if ( ! $old ) { throw new \RuntimeException( $conflict, 409 ); }
        return array( 'record' => $old, 'index' => design_library_index( $library ) );
    }
    if ( 'library_create' === $op ) {
        if ( $old ) { throw new \RuntimeException( '同名樣版已存在，請換一個名稱另存。', 409 ); }
    } elseif ( ! $old || $expected !== revision( $old ) ) {
        throw new \RuntimeException( $conflict, 409 );
    }
    if ( 'library_delete' === $op ) {
        unset( $library[ $key ] );
    } else {
        $library[ $key ] = array( 'name' => $old['name'] ?? $name, 'design' => local_design_snapshot( $draft ) );
    }
    write_option_snapshot( DESIGN_LIBRARY, $raw, maybe_serialize( $library ), $conflict );
    return array( 'key' => $key, 'index' => design_library_index( $library ) );
}
