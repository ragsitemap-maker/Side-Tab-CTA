<?php
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

function primary_lang() {
    $lang = function_exists( 'pll_default_language' ) ? pll_default_language( 'slug' ) : '';
    return $lang ?: get_locale();
}

function current_lang() {
    $lang = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '';
    return $lang ?: primary_lang();
}

function excluded_page( $settings, $page_id = null ) {
    if ( null === $page_id ) {
        if ( ! is_singular( 'page' ) ) { return false; }
        $page_id = get_queried_object_id();
    }
    foreach ( $settings['visibility']['excluded_pages'] as $selected ) {
        if ( 'page' !== get_post_type( $selected ) ) { continue; }
        if ( $selected === $page_id ) { return true; }
        if ( function_exists( 'pll_get_post_translations' )
            && in_array( $page_id, array_map( 'intval', pll_get_post_translations( $selected ) ), true ) ) {
            return true;
        }
    }
    return false;
}

function languages( $field = 'name' ) {
    $primary = primary_lang();
    $languages = array( $primary => 'locale' === $field ? get_locale() : $primary );
    if ( function_exists( 'pll_languages_list' ) ) {
        $slugs = pll_languages_list( array( 'fields' => 'slug', 'hide_empty' => false ) );
        $values = pll_languages_list( array( 'fields' => $field, 'hide_empty' => false ) );
        foreach ( $slugs as $i => $slug ) {
            $languages[ $slug ] = $values[ $i ] ?? $slug;
        }
    }
    return $languages;
}

function translated_type( $type ) {
    if ( ! function_exists( 'pll_default_language' ) || ! pll_default_language() ) {
        return false;
    }
    if ( 'page' === $type ) {
        return function_exists( 'pll_is_translated_post_type' ) && pll_is_translated_post_type( 'page' );
    }
    return function_exists( 'pll_is_translated_taxonomy' ) && pll_is_translated_taxonomy( $type );
}

function public_object( $type, $id, $lang ) {
    if ( 'page' === $type ) {
        $post = get_post( $id );
        if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
            return false;
        }
        if ( translated_type( $type ) && ( ! function_exists( 'pll_get_post_language' ) || pll_get_post_language( $id ) !== $lang ) ) {
            return false;
        }
        return $post;
    }
    $term = get_term( $id, $type );
    if ( ! $term || is_wp_error( $term ) ) {
        return false;
    }
    if ( translated_type( $type ) && ( ! function_exists( 'pll_get_term_language' ) || pll_get_term_language( $id ) !== $lang ) ) {
        return false;
    }
    return $term;
}

// An explicit override/fallback already identifies an object in the requested language.
function target_url( $target, $lang, $translate = false ) {
    $type = $target['type'];
    if ( 'none' === $type ) {
        return '';
    }
    if ( 'home' === $type ) {
        return function_exists( 'pll_home_url' ) && function_exists( 'pll_default_language' ) && pll_default_language()
            ? (string) pll_home_url( $lang ) : home_url( '/' );
    }
    if ( 'url' === $type ) {
        return $target['url'];
    }
    $id = $target['id'];
    if ( $translate && translated_type( $type ) ) {
        if ( ! public_object( $type, $id, primary_lang() ) ) {
            return '';
        }
        $api = 'page' === $type ? 'pll_get_post' : 'pll_get_term';
        $id = function_exists( $api ) ? (int) $api( $id, $lang ) : 0;
    }
    if ( ! $id || ! public_object( $type, $id, $lang ) ) {
        return '';
    }
    $url = 'page' === $type ? get_permalink( $id ) : get_term_link( $id, $type );
    return is_string( $url ) ? $url : '';
}

function button_appearance( $button, $preset ) {
    return array_replace( $button['style'], $button['preset_styles'][ $preset ] ?? array() );
}

function resolve_button( $button, $settings, $lang ) {
    $other = $lang !== primary_lang();
    $translation = $other ? ( $button['translations'][ $lang ] ?? array() ) : array();
    $source = $button['target'];
    $override = $translation['target'] ?? array( 'type' => 'none' );
    $label = ( $translation['label'] ?? '' ) !== '' ? $translation['label'] : $button['label'];
    $description = ( $translation['description'] ?? '' ) !== '' ? $translation['description'] : $button['description'];
    $row = array( 'id' => $button['id'], 'label' => $label, 'description' => '' === $description ? $label : $description,
        'icon' => $button['icon'], 'style' => button_appearance( $button, $settings['preset'] ),
        'tracking_name' => $button['tracking_name'] ?? '',
        'url' => '', 'reason' => 'unbound' );
    if ( 'none' === $source['type'] && 'none' === $override['type'] ) {
        return $row;
    }
    $reason = 'primary';
    if ( $other ) {
        $reason = in_array( $source['type'], array( 'url', 'home' ), true ) || ! translated_type( $source['type'] ) ? 'inherited' : 'translation';
    }
    $candidates = array( array( 'override', $override, false ), array( $reason, $source, $other ) );
    if ( $other && isset( $settings['fallbacks'][ $lang ] ) ) {
        $candidates[] = array( 'fallback', $settings['fallbacks'][ $lang ], false );
    }
    foreach ( $candidates as list( $reason, $target, $translate ) ) {
        $url = target_url( $target, $lang, $translate );
        if ( $url ) {
            $row['url'] = $url;
            $row['reason'] = $reason;
            return $row;
        }
    }
    $row['reason'] = 'unavailable';
    return $row;
}

function target_choices( $type, $lang, $search, $page ) {
    require_value( in_array( $type, array( 'page', 'category', 'post_tag' ), true ) && isset( languages()[ $lang ] ), '目標或語系無效。' );
    $limit = 25;
    $offset = ( $page - 1 ) * $limit;
    $filter = translated_type( $type ) ? array( 'lang' => $lang ) : array();
    if ( 'page' === $type ) {
        $query = new \WP_Query( $filter + array( 'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false,
            's' => $search, 'orderby' => array( 'title' => 'ASC', 'ID' => 'ASC' ), 'posts_per_page' => $limit + 1,
            'offset' => $offset, 'no_found_rows' => true, 'fields' => 'ids', 'suppress_filters' => false ) );
        $ids = $query->posts;
    } else {
        $ids = get_terms( $filter + array( 'taxonomy' => $type, 'hide_empty' => false, 'search' => $search,
            'number' => $limit + 1, 'offset' => $offset, 'orderby' => 'name', 'order' => 'ASC', 'fields' => 'ids' ) );
        require_value( ! is_wp_error( $ids ), '無法讀取分類清單。' );
    }
    $items = array();
    foreach ( array_slice( $ids, 0, $limit ) as $id ) {
        $obj = public_object( $type, (int) $id, $lang );
        if ( $obj ) {
            $name = 'page' === $type ? $obj->post_title : $obj->name;
            $items[] = array( 'id' => (int) $id, 'name' => $name ?: '（無標題）' );
        }
    }
    return array( 'items' => $items, 'more' => count( $ids ) > $limit );
}

