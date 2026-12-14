<?php
/** Portable design exchange. Site placement and button content belong to the local draft. */
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

function named_design_key( $name ) {
    $name = design_name( $name );
    $name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
    return 'custom-' . trim( preg_replace( '/[\s<>:"\/\\\\|?*]+/u', '-', $name ), '.-' );
}

function design_download_stem( $preset, $name ) {
    $suffix = '' === $name ? strtok( presets()[ $preset ], ' ' ) : named_design_key( $name );
    return 'side-tab-cta-design-' . $suffix;
}

function design_fields() {
    return array_diff_key( style_fields(), array_flip( array_merge( FONT_KEYS, array( 'position', 'offset' ) ) ) );
}

function export_design( $draft ) {
    $preset = $draft['preset'] ?? null;
    require_value( is_string( $preset ) && isset( presets()[ $preset ] ), '未知的設計樣版。' );
    $fields = design_fields();
    $style = clean_style( array_intersect_key( $draft['style'], $fields ) );
    $buttons = array();
    require_value( is_array( $draft['buttons'] ?? null ), '缺少有效的按鈕清單。' );
    foreach ( $draft['buttons'] as $item ) {
        $id = $item['id'] ?? null;
        require_value( valid_button_id( $id ) && ! isset( $buttons[ $id ] ), '按鈕 ID 無效或重複。' );
        $values = array_diff_key( clean_style( $item['style'] ?? null, button_style_fields() ), array_flip( FONT_KEYS ) );
        $layer = array_diff_key( clean_preset_style( $preset, $item['preset_styles'][ $preset ] ?? array() ), array_flip( FONT_KEYS ) );
        if ( $layer ) { $values['preset_style'] = (object) $layer; }
        $buttons[ $id ] = (object) $values;
    }
    return array(
        'format' => 'side-tab-cta/design', 'version' => 5, 'preset' => $preset,
        'style' => array_replace( array_fill_keys( array_keys( $fields ), '' ), $style ),
        'button_styles' => (object) $buttons, 'custom_css' => clean_stylesheet( $draft['custom_css'] ?? null ),
    );
}

function read_design( $file, $ids = array(), $legacy_id = '' ) {
    require_value( is_object( $file ) && 'side-tab-cta/design' === ( $file->format ?? null )
        && in_array( $file->version ?? null, array( 1, 2, 3, 4, 5 ), true ), '請選擇有效的 Side Tab 設計 JSON，站台備份請使用「還原完整備份」。' );
    require_value( is_string( $file->preset ?? null ) && isset( presets()[ $file->preset ] ), '未知的設計樣版。' );
    $keys = array( 'format', 'version', 'preset', 'style', 'custom_css' );
    $fields = design_fields();
    $button_fields = array_diff_key( button_style_fields(), array_flip( FONT_KEYS ) );
    $buttons = array();
    $css = clean_stylesheet( $file->custom_css ?? null );
    require_value( is_object( $file->style ?? null ), '設計檔缺少 style 物件。' );
    $style = get_object_vars( $file->style );
    if ( $file->version >= 3 ) {
        $keys[] = 'button_styles';
        require_value( is_object( $file->button_styles ?? null ), '設計檔缺少 button_styles 物件。' );
        foreach ( $file->button_styles as $id => $values ) {
            require_value( valid_button_id( $id ) && is_object( $values ), '個別按鈕設計格式不正確。' );
            $flat = get_object_vars( $values );
            $layer = array();
            if ( $file->version >= 4 && array_key_exists( 'preset_style', $flat ) ) {
                require_value( is_object( $flat['preset_style'] ), 'preset_style 必須是物件。' );
                $layer = clean_style( get_object_vars( $flat['preset_style'] ), $button_fields + preset_detail_fields( $file->preset ) );
                unset( $flat['preset_style'] );
            }
            $flat = clean_style( $flat, $button_fields );
            if ( $layer ) { $flat['preset_style'] = (object) $layer; }
            $buttons[ $id ] = (object) $flat;
        }
    } else {
        $needs_id = migrate_role_selectors( $css, '' ) !== $css;
        if ( 2 === $file->version ) {
            foreach ( array( 'background', 'foreground', 'hover' ) as $key ) {
                $legacy = 'featured' . ucfirst( $key );
                require_value( isset( $style[ $legacy ] ) && is_string( $style[ $legacy ] )
                    && ( '' === $style[ $legacy ] || preg_match( '/^#[a-f0-9]{6}$/iD', $style[ $legacy ] ) ), '舊設計的配色格式不正確。' );
                $needs_id = $needs_id || $style[ $legacy ] !== ( $style[ $key ] ?? '' );
            }
        }
        if ( $needs_id ) {
            if ( '' === $legacy_id ) {
                throw new \RuntimeException( '請指定舊版特色配色的對應按鈕，或選擇僅套用共用樣式。', 422 );
            }
            require_value( is_array( $ids ) && ( ':none' === $legacy_id || ( valid_button_id( $legacy_id ) && in_array( $legacy_id, $ids, true ) ) ), '請選擇清單中的按鈕。' );
            if ( ':none' === $legacy_id ) {
                $legacy_id = '';
            }
            foreach ( $ids as $id ) {
                require_value( valid_button_id( $id ), '無效的按鈕 ID。' );
            }
            $css = migrate_role_selectors( $css, $legacy_id );
        }
        if ( 2 === $file->version ) {
            $buttons = array_map( static function ( $item ) {
                return (object) clean_style( $item, button_style_fields() );
            }, migrate_role_palette( $style, $ids, $needs_id ? $legacy_id : '' ) );
        }
    }
    require_value( ! array_diff( array_keys( get_object_vars( $file ) ), $keys ), '設計檔含有外觀契約以外的欄位。' );
    // Migration may remove a formerly shared color to restore preset inheritance.
    $original = get_object_vars( $file->style );
    if ( 2 === $file->version ) {
        unset( $original['featuredBackground'], $original['featuredForeground'], $original['featuredHover'] );
    }
    $required = $file->version < 5 ? array_diff_key( $fields, array( 'labelColor' => true, 'descriptionColor' => true ) ) : $fields;
    require_value( ! array_diff_key( $required, $original ) && ! array_diff_key( $original, $fields ), '請保留 Design.md 的全部外觀欄位，預設值填空字串。' );
    $specified = array_filter( $style, static function ( $v ) { return '' !== $v; } );
    return array( 'preset' => $file->preset, 'style' => (object) clean_style( $specified ),
        'button_styles' => (object) $buttons, 'custom_css' => $css );
}

function design_markdown( $draft, $lang, $measurements = null, $name = '' ) {
    $design = export_design( $draft );
    $html = rail( $draft, $lang, true );
    $html_title = '目前主語系 HTML（含尚未綁定的預覽按鈕）';
    if ( '' === $html ) {
        $example = $draft;
        $example['buttons'] = array( defaults()['buttons'][0] );
        $example['buttons'][0]['id'] = 'example-button';
        $html = rail( $example, $lang, true );
        $html_title = '目前為零顆按鈕，以下為相同 renderer 產生的單顆結構範例';
    }
    $css = '';
    foreach ( css_files( $draft['preset'] ) as $file ) {
        $css .= "\n/* " . $file . " */\n" . file_get_contents( __DIR__ . '/../assets/' . $file );
    }
    $css .= "\n/* Preset collapsed width */\n" . preset_width_css( $draft['preset'] );
    $css .= "\n/* Site palette boundary */\n" . palette_boundary_css( $design['custom_css'] );
    $json = wp_json_encode( $design, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    preg_match_all( '/`+/', $css . $html . $json . $design['custom_css'] . $name, $matches );
    $fence = str_repeat( '`', max( array_merge( array( 2 ), array_map( 'strlen', $matches[0] ) ) ) + 1 );
    $block = static function ( $language, $content ) use ( $fence ) {
        return $fence . $language . "\n" . $content . "\n" . $fence . "\n";
    };
    $md = "# Side Tab CTA · Design\n\n外掛 " . VERSION . ' · DOM v1 · 設計 JSON v' . $design['version'] . ' · ' . presets()[ $draft['preset'] ] . ' · ' . $lang . "\n\n";
    if ( '' !== $name ) {
        $safe_name = str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), design_name( $name ) );
        $md .= '自訂樣版：' . addcslashes( $safe_name, '\\`*_[]' ) . "\n\n";
    }
    $stem = design_download_stem( $draft['preset'], $name );
    $md .= "本次設計檔\n\n" . $block( 'text', $stem . ".md\n" . $stem . '.json' ) . "\n";
    $md .= <<<'MARKDOWN'
## 三種操作保存的資料

三個操作都讀取編輯器當下的草稿。前台讀取「儲存設定」提交的內容。

| 操作 | 寫入位置 | 保存內容 |
| --- | --- | --- |
| 另存新樣版 | 本站樣版庫 `side_tab_cta_design_library` | 以自訂名稱保存基礎樣版、整組外觀（含字型、垂直位置與右邊距）及整份自訂 CSS。每個按鈕 ID 各存圖示來源、跨樣版外觀與目前這一款的個別覆寫。 |
| 儲存設定 | 本站使用中的設定 `side_tab_cta_settings` | 保存三頁的整份草稿，包含顯示開關、全站進場條件清單、OR／AND 符合方式、不顯示規則與播放頻率、基礎樣版、選填的自訂名稱、整組外觀、自訂 CSS，以及完整按鈕清單。清單保留順序、每顆按鈕的 ID、圖示、跨樣版與各款個別外觀、各語系的名稱、展開文案與目的地，以及每顆按鈕跨語系共用的 GTM 追蹤名稱。站台另存各語系的共用後備目的地。 |
| 匯出設計 JSON | 瀏覽器下載的 `.json` 檔 | 設計 JSON v5 攜帶基礎樣版、可交換的尺寸、間距、配色、字級與字重，以及整份自訂 CSS。`button_styles` 依 ID 收錄跨樣版外觀及目前這一款的 `preset_style`。 |

載入本站樣版時，只有草稿中 ID 相符的按鈕會取回圖示和外觀。按鈕清單、排列、文案、連結、翻譯、後備目的地、GTM 名稱及其他款的專屬覆寫與全站不顯示規則都沿用目前草稿。「更新樣版」會改寫選定的具名存檔。

匯入設計 JSON 時，目的站保留上述按鈕內容與順序，也保留圖示、各層的字型家族、工具列位置、全站進場時機、不顯示規則、播放頻率及顯示開關。自訂名稱用於下載檔名，JSON 的 `preset` 始終記錄七款之一的基礎樣版。匯出 Markdown 可取得同一份設計 JSON，以及本次草稿的 HTML 和 CSS，供設計交接使用。

## 設計檔名

「自訂樣版名稱」留白時，檔名採用所選出廠樣版的兩位編號。有名稱時，兩種檔案都使用 `side-tab-cta-design-custom-名稱` 為主體，分別加上 `.md` 與 `.json`。下載直接使用名稱欄的值，即使填入「02」，檔名也會使用 `custom-02`。

| 樣版 | Markdown 檔名 | 設計 JSON 檔名 |
| --- | --- | --- |
MARKDOWN;
    foreach ( presets() as $slug => $label ) {
        $base = design_download_stem( $slug, '' );
        $md .= "\n| $label | `$base.md` | `$base.json` |";
    }
    $custom = design_download_stem( $draft['preset'], '春季活動' );
    $md .= "\n| 自訂「春季活動」 | `$custom.md` | `$custom.json` |\n\n";
    $md .= <<<'MARKDOWN'
自訂名稱限 1–48 個字。中文保留，英文字母轉小寫。連續空白或檔名禁用字元（`< > : " / \ | ? *`）會合併成一個連字號，再去除名稱兩端的句點與連字號。例如「Spring / 春季」會使用 `custom-spring-春季`。另存時，名稱若產生與既有樣版相同的檔名主體，編輯器會提示改名。

## 外觀套用順序

1. **樣版預設**。前台與後台三頁共用 HTML、基礎 CSS 與目前樣版的樣式表。特效、材質與互動由各樣版繪製。
2. **基礎按鈕樣式**。站台的 `style` 供所有按鈕與語系共用。匯出 JSON 攜帶共用的尺寸、字重與色彩，空字串沿用樣版，允許零的數值欄位以 `0` 表示零。
3. **個別按鈕設計**。依穩定 ID 先套用「所有樣版」的欄位，再疊上「目前樣版」有填的欄位。清空單一欄位便繼承下一層。出廠與新增按鈕皆取得本站短 ID。已儲存的按鈕沿用原 ID。三顆範例中的一顆預填七組可編輯外觀。改名、排序及翻譯保留 ID 與外觀。從後台新增的按鈕會取得新 ID，個別設計從空白開始。
4. **整份自訂 CSS**。出廠 `custom_css` 為空字串。最後載入管理員的完整樣式表，依 CSS 級聯與選擇器優先序套用。設計匯入會取代整份樣式表。

## 依按鈕 ID 匯入設計 JSON v5

`button_styles` 以 HTML 的 `data-action` 為鍵。每顆的平面欄位套用所有樣版，內層 `preset_style` 只套用檔案的 `preset`。例如設計 04 的右邊線，從目標站最新匯出的 HTML 取得該顆的 `data-action`，用同一 ID 對應 `{"preset_style": {"edgeColor": "#ff4a59"}}`。不同站的同名按鈕可能有不同 ID。

| 設計檔內的 ID | 草稿的結果 |
| --- | --- |
| 列出已有的 ID | 取代該顆跨樣版及本樣版的可交換欄位。省略 `preset_style` 會清空本樣版的可交換欄位。其他樣版已存的疊層保留。 |
| 已有 ID 對應空物件 `{}` | 清除該顆在這兩層的可交換欄位，保留本站字型。 |
| 省略某個 ID | 保留該顆的所有個別設定。`"button_styles": {}` 保留全部按鈕的個別設定。 |
| 本站沒有的有效 ID | 略過該 ID。 |

`data-action` 對應按鈕 ID，`data-stcta-tracking` 對應管理員選填的點擊事件名稱。本站在每一層保留的字型家族欄位為 `fontFamily`、`labelFontFamily` 及 `descriptionFontFamily`。匯入後可預覽草稿，按「儲存設定」才套用到網站。
MARKDOWN;
    $md .= "\n\n" . trim( file_get_contents( __DIR__ . '/theme-contract.md' ) );
    $md .= "\n\nJSON 可交換的個別通用欄位包括 `" . implode( '`、`', array_keys( array_diff_key( button_style_fields(), array_flip( FONT_KEYS ) ) ) ) . "`。\n\n";
    $md .= "## DOM v1 與狀態\n\n| 選擇器 | 用途 |\n| --- | --- |\n";
    $md .= "| `.stcta` | 固定於右側的 nav，管理整組寬度與按鈕間距。 |\n| `[data-stcta-entry]` | static／waiting／shown／exiting；控制器管理進退場與同一動畫的自然 rollback，設計只提供效果。 |\n| `.stcta__button` | nav 的直屬連結，以 data-action 對應穩定 ID。可用 :hover、:focus-visible、:active 或 :nth-child()。 |\n";
    $md .= "| `.stcta__icon` | 連結的第一個子元素，容納 SVG、靜態圖片或 Lottie。 |\n| `.stcta__copy` | 第二個子元素，包含名稱與展開文案。 |\n| `.stcta__label` / `.stcta__description` | 分別負責名稱與展開文案的字型、字級、字重與文字色。 |\n| `.stcta__arrow` | 最後一個子元素，由樣版決定裝飾及顯示時機。 |\n\n";
    $md .= "未綁定的連結可供後台排版，前台會略過。\n\n## $html_title\n\n" . $block( 'html', $html );
    $md .= "\n## 管理員控制項與目前值\n\n| style 鍵 | 控制項 | 格式與範圍 | 目前覆寫 |\n| --- | --- | --- | --- |\n";
    foreach ( design_fields() as $key => $field ) {
        $unit = $field[5] ?? 'px';
        $range = 'color' === $field[1] ? '#rrggbb' : $field[2] . '–' . $field[3] . ' ' . $unit . '（JSON 整數）';
        $value = $design['style'][ $key ];
        $fallback = isset( $field[4] ) ? '樣版預設 ' . $field[4] . $unit : '依下方樣版 CSS 與斷點';
        if ( 'border-extension' === $draft['preset'] && 'labelFontSize' === $key ) {
            $fallback = '樣版預設 10px，寬桌機 11px';
        } elseif ( 'border-extension' === $draft['preset'] && 'labelFontWeight' === $key ) {
            $fallback = '樣版預設 500';
        }
        if ( 'buttonWidth' === $key ) {
            $width = preset_widths()[ $draft['preset'] ];
            $fallback = '樣版預設 ' . $width['width'] . 'px';
            foreach ( $width['at'] ?? array() as $media => $pixels ) {
                $fallback .= '，符合 `' . $media . '` 時 ' . $pixels . 'px';
            }
            if ( isset( $width['content'] ) ) {
                $fallback .= '；以上為寬度基準，符合 `' . $width['content'] . '` 時依內容計算，非固定寬度，實際尺寸見 Live Preview 實測';
            }
        }
        $md .= "| `$key` | " . $field[0] . " | $range | " . ( '' === $value ? $fallback : $value ) . " |\n";
    }
    if ( is_object( $measurements ) ) {
        $md .= "\n當前 Live Preview 實測（主語系、第一顆收合按鈕，單位 px）\n\n";
        foreach ( array( 'viewport' => '預覽視窗寬', 'rail' => '工具列寬', 'width' => '按鈕寬', 'height' => '按鈕高', 'iconWidth' => '圖示寬', 'iconHeight' => '圖示高' ) as $key => $label ) {
            if ( isset( $measurements->$key ) && is_numeric( $measurements->$key ) ) {
                $md .= '- ' . $label . ' ' . round( (float) $measurements->$key, 2 ) . "px\n";
            }
        }
    }
    $md .= "\n## 樣版與欄位 CSS\n\n依載入順序列出。nav 及個別連結上的 data-style 與行內變數反映本次覆寫。\n\n" . $block( 'css', trim( $css ) );
    $md .= "\n## 額外樣式表 custom_css\n\n每條選擇器從 Side Tab class 開始。可用偽元素、複合選擇器、@media、@keyframes stcta-*；媒體圖檔從圖示欄位管理。額外 CSS 最後載入，選擇器優先序照常生效。使用動畫時請提供減少動態效果的對應規則，並核對滑入與焦點狀態。\n\n";
    $md .= $block( 'css', $design['custom_css'] ) . "\n## Import-Ready JSON\n\n將下列 JSON 匯入設計面板，再儲存設定。\n\n" . $block( 'json', $json );
    return $md;
}
