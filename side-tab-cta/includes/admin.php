<?php
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/design.php';
require_once __DIR__ . '/design-library.php';

const ADMIN_PAGE = 'side-tab-cta';

function settings_action_links( $links ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        return $links;
    }
    $url = menu_page_url( ADMIN_PAGE, false );
    if ( '' === $url ) {
        return $links;
    }
    return array( 'settings' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings' ) . '</a>' ) + $links;
}

add_action( 'admin_menu', function () {
    $hook = add_menu_page( 'Side Tab CTA', 'Side Tab CTA', 'manage_options', ADMIN_PAGE, __NAMESPACE__ . '\\admin_page', 'dashicons-menu-alt3' );
    add_action( 'load-' . $hook, function () {
        wp_enqueue_media();
        wp_enqueue_style( 'side-tab-cta-panels', ASSETS . 'admin/panels.css', array(), VERSION );
        wp_enqueue_style( 'side-tab-cta-admin', ASSETS . 'admin/editor.css', array( 'side-tab-cta-panels' ), VERSION );
        wp_enqueue_script( 'side-tab-cta-editor', ASSETS . 'admin/editor.js', array( 'media-editor', 'jquery-ui-sortable', 'jquery-touch-punch' ), VERSION, true );
    } );
} );

function admin_page() {
    try {
        $settings = settings( true );
    } catch ( \RuntimeException $error ) {
        wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 503 ) );
    }
    $details = array_map( __NAMESPACE__ . '\\preset_detail_fields', array_keys( presets() ) );
    $boot = array( 'draft' => transport( $settings ), 'revision' => revision( $settings ),
        'library' => design_library_index( get_option( DESIGN_LIBRARY, array() ) ),
        'primary' => primary_lang(), 'languages' => languages(), 'presets' => presets(), 'fields' => style_fields(), 'buttonKeys' => array_keys( button_style_fields() ), 'designKeys' => array_keys( design_fields() ),
        'presetFields' => array_combine( array_keys( presets() ), $details ),
        'fontKeys' => FONT_KEYS, 'presetWidths' => preset_widths(), 'exampleCopy' => (object) site_example_copy(), 'entryLimit' => ENTRY_CONDITION_LIMIT,
        'visibilityPageLimit' => VISIBILITY_PAGE_LIMIT, 'visibilitySelectorLimit' => VISIBILITY_SELECTOR_LIMIT,
        'nonce' => wp_create_nonce( 'side_tab_cta_admin' ), 'endpoint' => admin_url( 'admin-ajax.php' ) );
    ?>
    <div class="wrap stc-admin" id="stc-editor">
        <h1>Side Tab CTA</h1>
        <div class="stc-top"><nav class="nav-tab-wrapper" aria-label="外掛設定">
        <button type="button" class="nav-tab" data-tab="playground">Playground</button>
        <button type="button" class="nav-tab nav-tab-active" data-tab="design">設計面板</button>
        <button type="button" class="nav-tab" data-tab="buttons">按鈕設置</button>
        </nav></div>
        <div class="stc-workspace" id="stc-workspace" data-view="design">
            <section id="stc-controls" aria-label="設定欄位"></section>
            <?php require __DIR__ . '/admin-preview.php'; ?>
            <footer class="stc-actions">
                <button type="button" class="button button-primary" id="stc-save">儲存設定</button>
                <span id="stc-status" role="status" aria-live="polite"></span>
                <label class="stc-background">深色背景 <input type="checkbox" id="stc-playground-dark" autocomplete="off"></label>
            </footer>
        </div>
        <dialog id="stc-leave-buttons" aria-labelledby="stc-leave-title" aria-describedby="stc-leave-info">
            <h2 id="stc-leave-title">按鈕設置尚未儲存</h2>
            <p id="stc-leave-info">儲存會套用整份草稿。放棄只會回復本頁的按鈕與語系編輯。</p>
            <div class="stc-line">
                <button type="button" class="button button-primary" id="stc-leave-save">儲存並切換</button>
                <button type="button" class="button" id="stc-leave-discard">放棄本頁變更並切換</button>
                <button type="button" class="button" id="stc-leave-stay" autofocus>繼續編輯</button>
            </div>
        </dialog>
        <script type="application/json" id="stc-config"><?php echo wp_json_encode( $boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
    </div>
    <?php
}

function admin_access() {
    if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'side_tab_cta_admin', 'nonce', false ) ) {
        wp_send_json_error( array( 'message' => '無權限或登入已逾時。' ), 403 );
    }
}

function preview_document( $draft, $markup, $request = 0 ) {
    $head = '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach ( google_font_urls( $draft ) as $url ) {
        $head .= '<link rel="stylesheet" href="' . esc_url( $url ) . '">';
    }
    foreach ( css_files( $draft['preset'] ) as $file ) {
        $head .= '<link rel="stylesheet" href="' . esc_url( ASSETS . $file . '?ver=' . VERSION ) . '">';
    }
    $head .= '<link rel="stylesheet" href="' . esc_url( ASSETS . 'admin/frame.css?ver=' . VERSION ) . '"><style>' . rail_design_css( $draft['preset'], $draft['custom_css'] ) . '</style>';
    $head .= '<script src="' . esc_url( ASSETS . 'entry.js?ver=' . VERSION ) . '"></script>';
    $scripts = '<script src="' . esc_url( ASSETS . 'layout.js' ) . '"></script>';
    if ( has_animation( $draft ) ) {
        $scripts .= '<script type="module" src="' . esc_url( ASSETS . 'motion.js' ) . '"></script>';
    }
    return '<!doctype html><html data-preview-request="' . (int) $request . '"><head>' . $head . '</head><body>' . $markup . $scripts . '</body></html>';
}

function json_settings_array( $value ) {
    if ( is_object( $value ) || is_array( $value ) ) {
        return array_map( __NAMESPACE__ . '\\json_settings_array', (array) $value );
    }
    return $value;
}

add_action( 'wp_ajax_side_tab_cta_editor', function () {
    admin_access();
    try {
        $raw = isset( $_POST['payload'] ) && is_string( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '';
        $payload = json_decode( $raw );
        require_value( is_object( $payload ), 'JSON 格式錯誤。' );
        $input = get_object_vars( $payload );
        $lang = $input['lang'] ?? primary_lang();
        require_value( is_string( $lang ) && isset( languages()[ $lang ] ), '語系已變更，請重新載入。' );
        $op = $input['op'] ?? '';
        if ( in_array( $op, array( 'library_load', 'library_delete' ), true ) ) {
            wp_send_json_success( library_action( $op, $input['name'] ?? '', $input['expected'] ?? '' ) );
        }
        if ( 'choices' === $op ) {
            $type = $input['type'] ?? '';
            $result = target_choices( $type, $lang, clean_text( $input['search'] ?? '' ), max( 1, absint( $input['page'] ?? 1 ) ) );
            $id = absint( $input['selected'] ?? 0 );
            $selected = $id ? public_object( $type, $id, $lang ) : false;
            $result['selectedName'] = $selected ? ( 'page' === $type ? $selected->post_title : $selected->name ) : '';
            wp_send_json_success( $result );
        }
        if ( 'import_design' === $op ) {
            wp_send_json_success( array( 'design' => read_design( $payload->design ?? null, $payload->buttonIds ?? array(), $payload->legacyId ?? '' ) ) );
        }
        if ( in_array( $payload->draft->schema ?? null, array( 5, 6, 7, 8, 9, 10 ), true ) ) {
            require_value( is_array( $payload->draft->buttons ?? null ), '按鈕必須是有順序的 JSON 陣列。' );
            foreach ( $payload->draft->buttons as $button ) {
                require_value( is_object( $button->style ?? null ), '個別按鈕的 style 必須是物件。' );
                if ( $payload->draft->schema >= 6 ) {
                    require_value( is_object( $button->preset_styles ?? null ), '個別按鈕的 preset_styles 必須是物件。' );
                    foreach ( $button->preset_styles as $layer ) {
                        require_value( is_object( $layer ), '個別樣版設計必須是物件。' );
                    }
                }
            }
        }
        if ( 'export_design' === $op ) {
            require_value( is_object( $payload->draft->style ?? null ), '外觀欄位格式錯誤。' );
            $design = export_design( json_settings_array( $payload->draft ) );
            wp_send_json_success( array( 'design' => $design, 'filename' => design_download_stem( $design['preset'], $input['name'] ?? '' ) . '.json' ) );
        }
        // Check the JSON type before PHP converts both {} and [] to the same array.
        require_value( is_array( $payload->draft->buttons ?? null ), '按鈕必須是有順序的 JSON 陣列。' );
        if ( in_array( $op, array( 'library_create', 'library_update' ), true ) ) {
            require_value( is_object( $payload->draft->style ?? null ), '外觀欄位格式錯誤。' );
            wp_send_json_success( library_action( $op, $input['name'] ?? '', $input['expected'] ?? '', json_settings_array( $payload->draft ) ) );
        }
        if ( in_array( $payload->draft->schema ?? null, array( 9, 10 ), true ) && 'preview' !== $op ) {
            require_value( is_object( $payload->draft->entry ?? null ), '進場時機必須是 JSON 物件。' );
            if ( 'rules' === ( $payload->draft->entry->mode ?? null ) ) {
                require_value( is_array( $payload->draft->entry->conditions ?? null ), '進場條件必須是有順序的 JSON 陣列。' );
                foreach ( $payload->draft->entry->conditions as $condition ) {
                    require_value( is_object( $condition ), '每項進場條件必須是 JSON 物件。' );
                }
            }
        }
        if ( 10 === ( $payload->draft->schema ?? null ) && 'preview' !== $op ) {
            $visibility = $payload->draft->visibility ?? null;
            require_value( is_object( $visibility ) && is_array( $visibility->excluded_pages ?? null )
                && is_array( $visibility->excluded_selectors ?? null ), '不顯示規則必須是物件，頁面與區塊必須是 JSON 陣列。' );
        }
        $input_draft = json_settings_array( $payload->draft );
        if ( 'preview' === $op && is_array( $input_draft ) ) {
            // A partially typed trigger must not block drawing the editing canvas.
            unset( $input_draft['entry'] );
            $input_draft['visibility'] = visibility_defaults();
        }
        $draft = clean_settings( $input_draft );
        switch ( $op ) {
            case 'validate':
                wp_send_json_success( array( 'draft' => transport( $draft ) ) );
                break;
            case 'save':
                wp_send_json_success( array( 'revision' => save_settings( $draft, $input['revision'] ?? '' ), 'draft' => transport( $draft ) ) );
                break;
            case 'check_saved':
                // A lost HTTP response can leave the editor unsure whether its last snapshot was published.
                $matches = maybe_serialize( $draft ) === stored_option_value();
                wp_send_json_success( array( 'revision' => $matches ? revision( $draft ) : null, 'draft' => $matches ? transport( $draft ) : null ) );
                break;
            case 'design':
                $name = $input['name'] ?? '';
                $filename = design_download_stem( $draft['preset'], $name ) . '.md';
                wp_send_json_success( array( 'markdown' => design_markdown( $draft, $lang, $payload->measurements ?? null, $name ), 'filename' => $filename ) );
                break;
            case 'preview':
                $rows = array();
                $html = rail( $draft, $lang, true, $rows );
                $request = is_int( $input['request'] ?? null ) ? $input['request'] : 0;
                wp_send_json_success( array( 'document' => preview_document( $draft, $html, $request ), 'rows' => $rows ) );
                break;
            default:
                throw new \InvalidArgumentException( '未知操作。' );
        }
    } catch ( \InvalidArgumentException $error ) {
        wp_send_json_error( array( 'message' => $error->getMessage() ), 400 );
    } catch ( \RuntimeException $error ) {
        wp_send_json_error( array( 'message' => $error->getMessage() ), $error->getCode() );
    }
} );

require_once __DIR__ . '/media.php';

