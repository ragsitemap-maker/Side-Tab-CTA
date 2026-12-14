<?php
namespace SideTabCTA;
defined( 'ABSPATH' ) || exit;

// Each pair contains the collapsed label and its expanded description.
const EXAMPLE_COPY = array(
    'en' => array(
        'pricing' => [ 'Pricing', 'Explore options' ],
        'contact' => [ 'Contact', 'Talk to our team' ],
        'trial' => [ 'Try free', 'Start exploring' ],
    ),
    'zh-hant' => array(
        'pricing' => [ '方案價格', '查看方案' ],
        'contact' => [ '聯絡我們', '與團隊聯繫' ],
        'trial' => [ '免費試用', '立即體驗' ],
    ),
    'ja' => array(
        'pricing' => [ '料金', 'プランを見る' ],
        'contact' => [ 'お問い合わせ', '担当者に相談する' ],
        'trial' => [ '無料体験', '今すぐ試す' ],
    ),
    'ko' => array(
        'pricing' => [ '요금', '요금제 살펴보기' ],
        'contact' => [ '문의하기', '담당자와 상담하기' ],
        'trial' => [ '무료 체험', '지금 시작하기' ],
    ),
    'es' => array(
        'pricing' => [ 'Precios', 'Ver los planes' ],
        'contact' => [ 'Contacto', 'Hablar con el equipo' ],
        'trial' => [ 'Prueba gratis', 'Empezar ahora' ],
    ),
    'fr' => array(
        'pricing' => [ 'Tarifs', 'Découvrir les offres' ],
        'contact' => [ 'Contact', 'Contacter notre équipe' ],
        'trial' => [ 'Essai gratuit', 'Essayer maintenant' ],
    ),
    'de' => array(
        'pricing' => [ 'Preise', 'Tarife ansehen' ],
        'contact' => [ 'Kontakt', 'Unser Team kontaktieren' ],
        'trial' => [ 'Gratis testen', 'Jetzt ausprobieren' ],
    ),
    'it' => array(
        'pricing' => [ 'Prezzi', 'Scopri i piani' ],
        'contact' => [ 'Contatti', 'Parla con il team' ],
        'trial' => [ 'Prova gratuita', 'Inizia ora' ],
    ),
    'nl' => array(
        'pricing' => [ 'Prijzen', 'Bekijk de tarieven' ],
        'contact' => [ 'Contact', 'Neem contact op' ],
        'trial' => [ 'Gratis proberen', 'Probeer het nu' ],
    ),
    'th' => array(
        'pricing' => [ 'ราคา', 'ดูแพ็กเกจ' ],
        'contact' => [ 'ติดต่อเรา', 'พูดคุยกับทีมงาน' ],
        'trial' => [ 'ทดลองใช้ฟรี', 'เริ่มใช้งานเลย' ],
    ),
    'id' => array(
        'pricing' => [ 'Harga', 'Lihat paket' ],
        'contact' => [ 'Hubungi kami', 'Bicara dengan tim kami' ],
        'trial' => [ 'Coba gratis', 'Mulai sekarang' ],
    ),
    'vi' => array(
        'pricing' => [ 'Bảng giá', 'Xem các gói' ],
        'contact' => [ 'Liên hệ', 'Trao đổi với chúng tôi' ],
        'trial' => [ 'Dùng thử miễn phí', 'Trải nghiệm ngay' ],
    ),
);

function example_locale_key( $locale ) {
    $parts = explode( '-', strtolower( str_replace( '_', '-', $locale ) ) );
    if ( 'zh' === $parts[0] ) {
        if ( in_array( 'hans', $parts, true ) ) {
            return '';
        }
        return array_intersect( [ 'hant', 'tw', 'hk', 'mo' ], $parts ) ? 'zh-hant' : '';
    }
    return $parts[0];
}

function site_example_copy() {
    $copy = array();
    foreach ( languages( 'locale' ) as $slug => $locale ) {
        $key = example_locale_key( $locale );
        if ( isset( EXAMPLE_COPY[ $key ] ) ) {
            $copy[ $slug ] = EXAMPLE_COPY[ $key ];
        }
    }
    ksort( $copy, SORT_STRING );
    return $copy;
}
