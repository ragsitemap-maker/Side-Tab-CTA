<?php
/** All three views use the rail frame; each view owns its surrounding controls. */
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;
?>
<section class="stc-preview" aria-label="即時預覽">
    <div class="stc-live-toolbar">
        <div class="stc-live-actions">
            <strong lang="en">Live Preview</strong>
            <button type="button" class="button" id="stc-entry-replay">重播進場</button>
            <button type="button" class="button" id="stc-exit-preview" title="切換顯示與隱藏；進退途中會反轉同一動畫，完成後再播放對應動畫。">預覽退場</button>
        </div>
        <div class="stc-live-devices">
            <div id="stc-live-device-slot"></div>
            <span id="stc-live-width" aria-live="polite"></span>
        </div>
        <label class="stc-background">深色背景 <input type="checkbox" id="stc-dark" autocomplete="off" checked></label>
    </div>
    <div class="stc-toolbar">
        <label class="stc-publish" title="儲存設定後套用至網站">
            <input type="checkbox" role="switch" id="stc-enabled">
            <span class="stc-toggle-slider" aria-hidden="true"></span>
            顯示於網站
        </label>
        <div id="stc-playground-device-slot">
            <div class="stc-device-group" role="group" aria-label="預覽裝置">
                <?php foreach ( array( 'desktop' => '桌面', 'tablet' => '平板', 'mobile' => '手機' ) as $device => $label ) : ?>
                    <button type="button" data-device="<?php echo esc_attr( $device ); ?>" aria-controls="stc-frame" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo 'desktop' === $device ? 'true' : 'false'; ?>">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <?php if ( 'desktop' === $device ) : ?>
                                <rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8m-4-4v4"/>
                            <?php else : ?>
                                <rect x="<?php echo 'tablet' === $device ? '4' : '5'; ?>" y="2" width="<?php echo 'tablet' === $device ? '16' : '14'; ?>" height="20" rx="2"/><path d="M12 18h.01"/>
                            <?php endif; ?>
                        </svg>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <span id="stc-device-size">桌面</span>
        <div id="stc-toolbar-languages">
            <div id="stc-languages" class="stc-lang-group" role="group" aria-label="預覽語系">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                <?php foreach ( $boot['languages'] as $code => $name ) : ?>
                    <button type="button" data-lang="<?php echo esc_attr( $code ); ?>" aria-pressed="<?php echo $code === $boot['primary'] ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $name ); ?>" aria-label="<?php echo esc_attr( $name ); ?>">
                        <span class="stc-lang-code"><?php echo esc_html( strtoupper( $code ) ); ?></span><span class="stc-lang-name"><?php echo esc_html( $name ); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div id="stc-preview-error" role="status" aria-live="polite"></div>
    <div id="stc-preview-loading" role="status" aria-atomic="true">
        <span class="stc-loader" aria-hidden="true">
            <span class="stc-loader__disc"></span>
            <span class="stc-loader__disc"></span>
            <span class="stc-loader__disc"></span>
        </span>
        <span id="stc-loading-label" class="screen-reader-text"></span>
    </div>
    <div class="stc-stage" id="stc-stage" data-device="desktop" aria-busy="false">
        <div class="stc-playground-hint" lang="zh-Hant">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M15 4v16m0-11h6m-6 6h6"/></svg>
            <p><strong>Playground</strong></p><p id="stc-playground-message" aria-live="polite"></p>
        </div>
        <iframe title="Side Tab CTA 即時預覽" id="stc-frame"></iframe>
    </div>
</section>
