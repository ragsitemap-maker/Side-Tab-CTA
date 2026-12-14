<?php
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

// Use a scoped media upload for formats absent from the standard image picker.
add_action( 'wp_ajax_side_tab_cta_animation', function () {
    admin_access();
    if ( ! current_user_can( 'upload_files' ) ) {
        wp_send_json_error( array( 'message' => '沒有媒體上傳權限。' ), 403 );
    }
    try {
        $file = $_FILES['animation'] ?? array();
        $path = $file['tmp_name'] ?? '';
        require_value( is_string( $path ) && is_uploaded_file( $path ) && UPLOAD_ERR_OK === $file['error'], '未收到完整檔案。' );
        $ext = strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) );
        require_value( in_array( $ext, array( 'json', 'lottie' ), true ), '請使用 .lottie 或 Lottie 動畫 JSON。' );
        if ( 'json' === $ext ) {
            $animation = json_decode( file_get_contents( $path ), true );
            require_value( is_array( $animation ) && isset( $animation['layers'], $animation['fr'], $animation['v'] )
                && is_array( $animation['layers'] ) && is_numeric( $animation['fr'] ), '此 JSON 缺少 Lottie 動畫資料。' );
        } else {
            require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
            $archive = new \PclZip( $path );
            $entries = $archive->listContent();
            $valid = false;
            foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
                if ( 'manifest.json' === $entry['filename'] && $entry['size'] > 0 && $entry['size'] < 262144 ) {
                    $parts = $archive->extract( PCLZIP_OPT_BY_INDEX, $entry['index'], PCLZIP_OPT_EXTRACT_AS_STRING );
                    $manifest = json_decode( $parts[0]['content'] ?? '', true );
                    $valid = ! empty( $manifest['animations'] ) && is_array( $manifest['animations'] );
                    break;
                }
            }
            require_value( $valid, '無法讀取 .lottie 動畫清單。' );
        }
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $mime = 'json' === $ext ? 'application/json' : 'application/zip';
        $verified = static function ( $result, $candidate ) use ( $path, $ext, $mime ) {
            return $candidate === $path ? array( 'ext' => $ext, 'type' => $mime, 'proper_filename' => false ) : $result;
        };
        add_filter( 'wp_check_filetype_and_ext', $verified, 10, 2 );
        try {
            $id = media_handle_upload( 'animation', 0, array(), array( 'test_form' => false, 'mimes' => array( $ext => $mime ) ) );
        } finally {
            remove_filter( 'wp_check_filetype_and_ext', $verified, 10 );
        }
        require_value( ! is_wp_error( $id ), is_wp_error( $id ) ? $id->get_error_message() : '' );
        wp_send_json_success( array( 'url' => wp_get_attachment_url( $id ) ) );
    } catch ( \InvalidArgumentException $error ) {
        wp_send_json_error( array( 'message' => $error->getMessage() ), 400 );
    }
} );

