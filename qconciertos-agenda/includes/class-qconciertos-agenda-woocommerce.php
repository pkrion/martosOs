<?php
/**
 * WooCommerce integration for concert banners.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_WooCommerce {

    /**
     * Initialise hooks if WooCommerce exists.
     */
    public function init() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        add_action( 'save_post_q_concierto', array( $this, 'ensure_banner_product' ), 20, 3 );
        add_filter( 'the_content', array( $this, 'inject_banner_cta' ) );
    }

    /**
     * Ensure a hidden product exists for the concert banner.
     */
    public function ensure_banner_product( $post_id, $post, $update ) {
        $price = get_post_meta( $post_id, '_q_concierto_banner_price', true );
        if ( '' === $price ) {
            return;
        }

        $product_id = get_post_meta( $post_id, '_qconciertos_banner_product', true );
        $product    = $product_id ? wc_get_product( $product_id ) : null;

        if ( ! $product ) {
            $product_id = wp_insert_post(
                array(
                    'post_type'   => 'product',
                    'post_title'  => get_the_title( $post_id ) . ' - Banner',
                    'post_status' => 'publish',
                    'post_content'=> __( 'Compra el banner promocional para este concierto.', 'qconciertos-agenda' ),
                )
            );

            if ( ! is_wp_error( $product_id ) ) {
                wp_set_object_terms( $product_id, 'simple', 'product_type' );
            }
        }

        if ( $product_id && ! is_wp_error( $product_id ) ) {
            update_post_meta( $product_id, '_price', wc_format_decimal( $price ) );
            update_post_meta( $product_id, '_regular_price', wc_format_decimal( $price ) );
            update_post_meta( $product_id, '_tax_status', 'none' );
            update_post_meta( $product_id, '_stock_status', 'instock' );
            update_post_meta( $product_id, '_sold_individually', 'yes' );
            update_post_meta( $product_id, '_virtual', 'yes' );
            update_post_meta( $product_id, '_downloadable', 'no' );
            update_post_meta( $product_id, '_visibility', 'hidden' );
            update_post_meta( $post_id, '_qconciertos_banner_product', $product_id );
        }
    }

    /**
     * Inject call to action in concert single content.
     */
    public function inject_banner_cta( $content ) {
        if ( ! is_singular( 'q_concierto' ) ) {
            return $content;
        }

        $product_id = get_post_meta( get_the_ID(), '_qconciertos_banner_product', true );
        $price      = get_post_meta( get_the_ID(), '_q_concierto_banner_price', true );

        if ( empty( $product_id ) || empty( $price ) ) {
            return $content;
        }

        $affiliate        = get_post_meta( get_the_ID(), '_q_concierto_affiliate', true );
        $uber_enabled     = '1' === get_post_meta( get_the_ID(), '_q_concierto_uber_enabled', true );
        $uber_link        = get_post_meta( get_the_ID(), '_q_concierto_uber_link', true );
        $booking_enabled  = '1' === get_post_meta( get_the_ID(), '_q_concierto_booking_enabled', true );
        $booking_link     = get_post_meta( get_the_ID(), '_q_concierto_booking_link', true );

        $cta  = '<div class="qconciertos-banner-cta">';
        $cta .= '<h2>' . esc_html__( 'Potencia tu concierto', 'qconciertos-agenda' ) . '</h2>';
        $cta .= '<p>' . esc_html__( 'Reserva ahora el banner destacado y activa el transporte para tus fans.', 'qconciertos-agenda' ) . '</p>';
        $cta .= '<a class="button button-primary" href="' . esc_url( wc_get_cart_url() . '?add-to-cart=' . $product_id ) . '">' . sprintf( esc_html__( 'Comprar banner (%s)', 'qconciertos-agenda' ), esc_html( wp_strip_all_tags( wc_price( $price ) ) ) ) . '</a>';

        if ( $affiliate ) {
            $cta .= '<p><a class="qconciertos-affiliate" href="' . esc_url( $affiliate ) . '" target="_blank" rel="nofollow sponsored">' . esc_html__( 'Descubre ofertas exclusivas', 'qconciertos-agenda' ) . '</a></p>';
        }

        if ( $uber_enabled && $uber_link ) {
            $cta .= '<p><a class="qconciertos-uber" href="' . esc_url( $uber_link ) . '" target="_blank" rel="nofollow sponsored">' . esc_html__( 'Viaja con Uber al concierto', 'qconciertos-agenda' ) . '</a></p>';
        }

        if ( $booking_enabled && $booking_link ) {
            $cta .= '<p><a class="qconciertos-booking" href="' . esc_url( $booking_link ) . '" target="_blank" rel="nofollow sponsored">' . esc_html__( 'Reserva alojamiento cercano', 'qconciertos-agenda' ) . '</a></p>';
        }

        $cta .= '</div>';

        return $content . $cta;
    }
}
