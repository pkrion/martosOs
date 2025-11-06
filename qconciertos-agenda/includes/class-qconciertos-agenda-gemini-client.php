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
        $structure = <<<'PROMPT'
Eres un asistente experto en industria musical. Con la información de la sala debes devolver un JSON con la estructura:
{
  "concerts": [
    {
      "title": string,
      "start": ISO 8601 datetime,
      "end": ISO 8601 datetime opcional,
      "description": texto enriquecido,
      "banner_price": precio recomendado opcional,
      "affiliate": url opcional,
      "uber": url opcional
    }
  ]
}

PROMPT;
        $prompt  = $structure;
        $prompt .= 'Sala: ' . wp_json_encode( $venue ) . "
";
        $prompt .= 'Incluye únicamente conciertos futuros verificados a partir de hoy. Evita duplicados y respeta los datos existentes. Si no hay información fiable responde {"concerts": []}.';

        return $prompt;
    }

    /**
     * Build prompt for articles.
     */
    protected function build_article_prompt( array $concerts ) {
        $structure = <<<'PROMPT'
Genera contenido editorial en español para QConciertos en formato JSON:
{
  "title": string,
  "excerpt": string corto SEO,
  "content": html seguro
}

PROMPT;
        $prompt  = $structure;
        $prompt .= 'Basado en estos conciertos destacados: ' . wp_json_encode( $concerts ) . '. ';
        $prompt .= 'Crea titulares atractivos, llamados a la acción y menciona oportunidades de banner y transporte con Uber.';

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
