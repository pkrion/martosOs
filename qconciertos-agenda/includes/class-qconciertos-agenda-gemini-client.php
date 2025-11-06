<?php
/**
 * Gemini API client wrapper.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Gemini_Client {

    const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-pro:generateContent';

    /**
     * Fetch concerts for a venue using Gemini.
     *
     * @param array $venue Venue metadata.
     * @return array
     */
    public function fetch_concerts_for_venue( array $venue ) {
        $prompt   = $this->build_concert_prompt( $venue );
        $result   = $this->request_gemini( $prompt );
        $concerts = $this->parse_json_from_response( $result );

        return array(
            'concerts' => isset( $concerts['concerts'] ) ? $concerts['concerts'] : $concerts,
        );
    }

    /**
     * Generate editorial article.
     */
    public function generate_editorial_article( array $concerts ) {
        $prompt  = $this->build_article_prompt( $concerts );
        $result  = $this->request_gemini( $prompt );
        $article = $this->parse_json_from_response( $result );

        if ( empty( $article ) ) {
            return array();
        }

        return $article;
    }

    /**
     * Perform the HTTP request to Gemini.
     */
    protected function request_gemini( $prompt ) {
        $api_key = qconciertos_agenda_get_option( 'gemini_api_key' );
        if ( empty( $api_key ) ) {
            return array();
        }

        $response = wp_remote_post(
            add_query_arg( array( 'key' => $api_key ), self::API_BASE ),
            array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                ),
                'body'    => wp_json_encode(
                    array(
                        'contents'       => array(
                            array(
                                'parts' => array(
                                    array(
                                        'text' => $prompt,
                                    ),
                                ),
                            ),
                        ),
                        'safetySettings' => array(
                            array(
                                'category'  => 'HARM_CATEGORY_SEXUAL',
                                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE',
                            ),
                            array(
                                'category'  => 'HARM_CATEGORY_HATE_SPEECH',
                                'threshold' => 'BLOCK_MEDIUM_AND_ABOVE',
                            ),
                        ),
                    )
                ),
                'timeout' => 45,
            )
        );

        if ( is_wp_error( $response ) ) {
            return array();
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( ! isset( $data['candidates'][0]['content']['parts'][0]['text'] ) ) {
            return array();
        }

        return $data['candidates'][0]['content']['parts'][0]['text'];
    }

    /**
     * Build prompt for concerts.
     */
    protected function build_concert_prompt( array $venue ) {
        $window         = absint( qconciertos_agenda_get_option( 'sync_window_days', 30 ) );
        $banner_default = qconciertos_agenda_get_option( 'banner_base_price', '' );

        $structure = <<<'PROMPT'
Eres un asistente experto en agenda musical española. Devuelve únicamente JSON válido con la siguiente estructura:
{
  "concerts": [
    {
      "title": string,
      "start": ISO 8601 datetime,
      "end": ISO 8601 datetime opcional,
      "description": texto HTML seguro,
      "artists": texto con artistas principales,
      "genres": [lista de géneros],
      "status": "pendiente"|"confirmado"|"cancelado"|"finalizado",
      "origin": "ia",
      "price_min": precio mínimo opcional,
      "price_max": precio máximo opcional,
      "banner_price": precio recomendado opcional,
      "banner_status": "available"|"reserved"|"sold",
      "affiliate_links": [ {"label": string, "url": string} ],
      "ticket_url": url opcional,
      "uber": url opcional
    }
  ]
}

PROMPT;
        $prompt  = $structure;
        $prompt .= 'Sala: ' . wp_json_encode( $venue ) . "\n";
        $prompt .= 'Investiga eventos confirmados para los próximos ' . max( 7, $window ) . ' días. ';
        $prompt .= 'Evita duplicar conciertos ya registrados y prioriza fuentes oficiales (web, redes sociales verificadas, promotores). ';
        $prompt .= 'Utiliza "banner_status":"available" cuando no exista patrocinio. Para "banner_price" usa la referencia disponible o sugiere ' . ( $banner_default ? $banner_default : 'un precio razonable' ) . '. ';
        $prompt .= 'Incluye afiliados fiables de ticketing y enlaces de transporte sólo cuando haya mención explícita. Si no existe información fiable responde {"concerts": []}.';

        return $prompt;
    }

    /**
     * Build prompt for articles.
     */
    protected function build_article_prompt( array $concerts ) {
        $structure = <<<'PROMPT'
Responde exclusivamente con JSON que contenga las claves "title", "excerpt" y "content". "content" debe ser HTML semántico y seguro.

PROMPT;
        $language      = qconciertos_agenda_get_option( 'article_language', 'español' );
        $tone          = qconciertos_agenda_get_option( 'article_tone', 'entusiasta y experto' );
        $length        = absint( qconciertos_agenda_get_option( 'article_length', 900 ) );
        $structure_pref = qconciertos_agenda_get_option( 'article_structure', 'H1 introductorio, H2 por ciudad o temática, listados y CTA final.' );
        $cta           = qconciertos_agenda_get_option( 'article_call_to_action', 'Descubre más conciertos y reserva tu banner destacado.' );

        $prompt  = $structure;
        $prompt .= 'Idioma: ' . $language . '. Tono: ' . $tone . '. Longitud aproximada: ' . $length . ' palabras. ';
        $prompt .= 'Usa esta información actualizada de conciertos: ' . wp_json_encode( $concerts ) . '. ';
        $prompt .= 'Sigue esta estructura: ' . $structure_pref . '. Añade recomendaciones de afiliados y oportunidades de patrocinio cuando encaje. Finaliza con la llamada a la acción: ' . $cta . '.';

        return $prompt;
    }

    /**
     * Parse JSON out of Gemini response text.
     */
    protected function parse_json_from_response( $text ) {
        if ( empty( $text ) ) {
            return array();
        }

        $text = trim( $text );

        if ( preg_match( '/```json\s*(.*?)```/s', $text, $matches ) ) {
            $text = $matches[1];
        }

        $decoded = json_decode( $text, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return array();
        }

        return $decoded;
    }
}
