<?php
/**
 * Google Sheets synchronisation helper.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Qconciertos_Agenda_Sheets {

    /**
     * Logger instance.
     *
     * @var Qconciertos_Agenda_Logger
     */
    protected $logger;

    /**
     * Constructor.
     */
    public function __construct( Qconciertos_Agenda_Logger $logger ) {
        $this->logger = $logger;
    }

    /**
     * Process the Google Sheet and upsert salas.
     *
     * @return array
     */
    public function sync() {
        if ( ! qconciertos_agenda_get_option( 'sheets_enabled', false ) ) {
            return array(
                'processed' => 0,
                'created'   => 0,
                'updated'   => 0,
                'skipped'   => 0,
            );
        }

        $rows = $this->fetch_rows();
        if ( empty( $rows ) ) {
            $this->logger->log( 'sheets', __( 'No se han recuperado filas de Google Sheets.', 'qconciertos-agenda' ) );
            return array(
                'processed' => 0,
                'created'   => 0,
                'updated'   => 0,
                'skipped'   => 0,
            );
        }

        $headers = array_shift( $rows );
        $headers = $this->normalise_headers( $headers );

        $summary = array(
            'processed' => 0,
            'created'   => 0,
            'updated'   => 0,
            'skipped'   => 0,
        );

        foreach ( $rows as $index => $row ) {
            $summary['processed']++;

            $data = $this->map_row( $headers, $row );
            if ( empty( $data['title'] ) ) {
                $summary['skipped']++;
                continue;
            }

            $row_id = isset( $data['sheet_row_id'] ) && $data['sheet_row_id'] ? $data['sheet_row_id'] : ( $index + 2 );
            $post_id = $this->find_existing_sala( $data, $row_id );

            $result = $post_id ? $this->update_sala( $post_id, $data, $row_id ) : $this->create_sala( $data, $row_id );
            if ( $result ) {
                $summary[ $post_id ? 'updated' : 'created' ]++;
            } else {
                $summary['skipped']++;
            }
        }

        $this->logger->log( 'sheets', __( 'Sincronización de salas desde Google Sheets completada.', 'qconciertos-agenda' ), $summary );

        return $summary;
    }

    /**
     * Fetch rows using the configured mode.
     *
     * @return array
     */
    protected function fetch_rows() {
        $feed_url = trim( qconciertos_agenda_get_option( 'sheets_feed_url' ) );
        $sheet_id = trim( qconciertos_agenda_get_option( 'sheets_sheet_id' ) );
        $range    = qconciertos_agenda_get_option( 'sheets_range', 'Salas!A:Z' );
        $api_key  = trim( qconciertos_agenda_get_option( 'sheets_api_key' ) );
        $gid      = trim( qconciertos_agenda_get_option( 'sheets_gid' ) );

        if ( $feed_url ) {
            $response = wp_remote_get( $feed_url );
            if ( is_wp_error( $response ) ) {
                $this->logger->log( 'sheets_error', __( 'Error obteniendo el CSV publicado de Google Sheets.', 'qconciertos-agenda' ), array( 'message' => $response->get_error_message() ) );
                return array();
            }

            $csv = wp_remote_retrieve_body( $response );
            if ( ! $csv ) {
                return array();
            }

            return $this->parse_csv( $csv );
        }

        if ( ! $sheet_id ) {
            return array();
        }

        $url = sprintf( 'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s', rawurlencode( $sheet_id ), rawurlencode( $range ) );
        if ( $api_key ) {
            $url = add_query_arg( 'key', $api_key, $url );
        }

        $response = wp_remote_get( $url );
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) >= 400 ) {
            // Fall back to CSV export if possible.
            if ( $sheet_id && $gid ) {
                $fallback = sprintf( 'https://docs.google.com/spreadsheets/d/%s/export?format=csv&gid=%s', rawurlencode( $sheet_id ), rawurlencode( $gid ) );
                $alt      = wp_remote_get( $fallback );
                if ( ! is_wp_error( $alt ) && wp_remote_retrieve_response_code( $alt ) < 400 ) {
                    return $this->parse_csv( wp_remote_retrieve_body( $alt ) );
                }
            }

            if ( is_wp_error( $response ) ) {
                $this->logger->log( 'sheets_error', __( 'Error al invocar la API de Google Sheets.', 'qconciertos-agenda' ), array( 'message' => $response->get_error_message() ) );
            } else {
                $this->logger->log( 'sheets_error', __( 'Respuesta inesperada de la API de Google Sheets.', 'qconciertos-agenda' ), array( 'code' => wp_remote_retrieve_response_code( $response ) ) );
            }

            return array();
        }

        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $data['values'] ) || ! is_array( $data['values'] ) ) {
            return array();
        }

        return $data['values'];
    }

    /**
     * Parse CSV contents into array rows.
     *
     * @param string $csv CSV data.
     * @return array
     */
    protected function parse_csv( $csv ) {
        $lines = preg_split( '/\r?\n/', trim( $csv ) );
        $rows  = array();

        foreach ( $lines as $line ) {
            if ( '' === trim( $line ) ) {
                continue;
            }

            $rows[] = str_getcsv( $line );
        }

        return $rows;
    }

    /**
     * Normalise headers to snake case.
     *
     * @param array $headers Headers.
     * @return array
     */
    protected function normalise_headers( $headers ) {
        $normalised = array();
        foreach ( $headers as $header ) {
            $clean = strtolower( remove_accents( $header ) );
            $clean = preg_replace( '/[^a-z0-9]+/', '_', $clean );
            $clean = trim( $clean, '_' );
            $normalised[] = $clean;
        }

        return $normalised;
    }

    /**
     * Map a row to structured data.
     *
     * @param array $headers Normalised headers.
     * @param array $row     Row values.
     * @return array
     */
    protected function map_row( $headers, $row ) {
        $map = array(
            'nombre_de_sala' => 'title',
            'nombre'         => 'title',
            'sala'           => 'title',
            'localidad'      => 'localidad',
            'ciudad'         => 'ciudad',
            'provincia'      => 'provincia',
            'codigo_postal'  => 'codigo_postal',
            'cp'             => 'codigo_postal',
            'postal'         => 'codigo_postal',
            'pais'           => 'pais',
            'lat'            => 'lat',
            'latitude'       => 'lat',
            'lng'            => 'lng',
            'longitud'       => 'lng',
            'telefono'       => 'telefono',
            'phone'          => 'telefono',
            'web'            => 'web',
            'sitio_web'      => 'web',
            'correo'         => 'correo',
            'email'          => 'correo',
            'facebook'       => 'facebook_url',
            'instagram'      => 'instagram_url',
            'tiktok'         => 'tiktok_url',
            'id'             => 'external_id',
            'sala_id'        => 'external_id',
            'sheet_row_id'   => 'sheet_row_id',
            'fuente'         => 'fuente',
            'ia'             => 'ia_enabled',
            'ia_enabled'     => 'ia_enabled',
            'estado'         => 'estado',
        );

        $data = array();
        foreach ( $headers as $index => $header ) {
            if ( ! isset( $row[ $index ] ) || '' === trim( $row[ $index ] ) ) {
                continue;
            }

            $value = trim( $row[ $index ] );
            if ( isset( $map[ $header ] ) ) {
                $key = $map[ $header ];
                switch ( $key ) {
                    case 'telefono':
                        $data[ $key ] = qconciertos_agenda_normalise_phone( $value );
                        break;
                    case 'lat':
                    case 'lng':
                        $data[ $key ] = str_replace( ',', '.', $value );
                        break;
                    case 'ia_enabled':
                        $data[ $key ] = in_array( strtolower( $value ), array( '1', 'si', 'sí', 'yes', 'true' ), true ) ? '1' : '0';
                        break;
                    default:
                        $data[ $key ] = $value;
                }
            }
        }

        return $data;
    }

    /**
     * Find existing sala by external identifiers or name/location.
     *
     * @param array $data   Row data.
     * @param int   $row_id Row index.
     * @return int
     */
    protected function find_existing_sala( $data, $row_id ) {
        $meta_queries = array();

        if ( ! empty( $data['external_id'] ) ) {
            $meta_queries[] = array(
                'key'   => '_q_sala_external_id',
                'value' => sanitize_text_field( $data['external_id'] ),
            );
        }

        if ( $row_id ) {
            $meta_queries[] = array(
                'key'   => '_q_sala_sheet_row_id',
                'value' => (string) $row_id,
            );
        }

        if ( $meta_queries ) {
            $query = new WP_Query(
                array(
                    'post_type'      => 'q_sala',
                    'posts_per_page' => 1,
                    'post_status'    => array( 'publish', 'draft' ),
                    'fields'         => 'ids',
                    'meta_query'     => array_merge( array( 'relation' => 'OR' ), $meta_queries ),
                )
            );

            if ( $query->have_posts() ) {
                return (int) $query->posts[0];
            }
        }

        $localidad = isset( $data['localidad'] ) ? sanitize_text_field( $data['localidad'] ) : '';
        $title     = sanitize_text_field( $data['title'] );

        if ( $title && $localidad ) {
            $query = new WP_Query(
                array(
                    'post_type'      => 'q_sala',
                    'posts_per_page' => 1,
                    'post_status'    => array( 'publish', 'draft' ),
                    'fields'         => 'ids',
                    'title'          => $title,
                    'meta_query'     => array(
                        array(
                            'key'   => '_q_sala_localidad',
                            'value' => $localidad,
                        ),
                    ),
                )
            );

            if ( $query->have_posts() ) {
                return (int) $query->posts[0];
            }
        }

        return 0;
    }

    /**
     * Create a new sala post.
     *
     * @param array $data   Sala data.
     * @param int   $row_id Row identifier.
     * @return bool
     */
    protected function create_sala( $data, $row_id ) {
        $post_id = wp_insert_post(
            array(
                'post_type'   => 'q_sala',
                'post_status' => 'publish',
                'post_title'  => sanitize_text_field( $data['title'] ),
                'post_content'=> isset( $data['descripcion'] ) ? wp_kses_post( $data['descripcion'] ) : '',
            )
        );

        if ( is_wp_error( $post_id ) ) {
            return false;
        }

        $this->update_sala_meta( $post_id, $data, $row_id );
        $this->assign_city_term( $post_id, $data );

        return true;
    }

    /**
     * Update an existing sala.
     *
     * @param int   $post_id Sala ID.
     * @param array $data    New data.
     * @param int   $row_id  Row identifier.
     * @return bool
     */
    protected function update_sala( $post_id, $data, $row_id ) {
        wp_update_post(
            array(
                'ID'          => $post_id,
                'post_title'  => sanitize_text_field( $data['title'] ),
            )
        );

        $this->update_sala_meta( $post_id, $data, $row_id );
        $this->assign_city_term( $post_id, $data );

        return true;
    }

    /**
     * Persist meta and housekeeping fields.
     *
     * @param int   $post_id Sala ID.
     * @param array $data    Data.
     * @param int   $row_id  Sheet row.
     */
    protected function update_sala_meta( $post_id, $data, $row_id ) {
        $meta = array(
            '_q_sala_localidad'             => isset( $data['localidad'] ) ? sanitize_text_field( $data['localidad'] ) : '',
            '_q_sala_provincia'             => isset( $data['provincia'] ) ? sanitize_text_field( $data['provincia'] ) : '',
            '_q_sala_codigo_postal'         => isset( $data['codigo_postal'] ) ? sanitize_text_field( $data['codigo_postal'] ) : '',
            '_q_sala_pais'                  => isset( $data['pais'] ) ? sanitize_text_field( $data['pais'] ) : 'España',
            '_q_sala_lat'                   => isset( $data['lat'] ) ? sanitize_text_field( $data['lat'] ) : '',
            '_q_sala_lng'                   => isset( $data['lng'] ) ? sanitize_text_field( $data['lng'] ) : '',
            '_q_sala_telefono'              => isset( $data['telefono'] ) ? sanitize_text_field( $data['telefono'] ) : '',
            '_q_sala_web'                   => isset( $data['web'] ) ? esc_url_raw( $data['web'] ) : '',
            '_q_sala_correo'                => isset( $data['correo'] ) ? sanitize_email( $data['correo'] ) : '',
            '_q_sala_facebook_url'          => isset( $data['facebook_url'] ) ? esc_url_raw( $data['facebook_url'] ) : '',
            '_q_sala_instagram_url'         => isset( $data['instagram_url'] ) ? esc_url_raw( $data['instagram_url'] ) : '',
            '_q_sala_tiktok_url'            => isset( $data['tiktok_url'] ) ? esc_url_raw( $data['tiktok_url'] ) : '',
            '_q_sala_fuente'                => isset( $data['fuente'] ) ? sanitize_text_field( $data['fuente'] ) : 'Google Sheets',
            '_q_sala_external_id'           => isset( $data['external_id'] ) ? sanitize_text_field( $data['external_id'] ) : '',
            '_q_sala_sheet_row_id'          => (string) $row_id,
            '_q_sala_last_sheet_sync'       => current_time( 'mysql' ),
            '_q_sala_estado'                => isset( $data['estado'] ) ? sanitize_text_field( $data['estado'] ) : 'activo',
            '_q_sala_ia_enabled'            => isset( $data['ia_enabled'] ) ? $data['ia_enabled'] : '1',
        );

        foreach ( $meta as $key => $value ) {
            update_post_meta( $post_id, $key, $value );
        }
    }

    /**
     * Assign city taxonomy term.
     *
     * @param int   $post_id Sala ID.
     * @param array $data    Data.
     */
    protected function assign_city_term( $post_id, $data ) {
        $city = '';
        if ( ! empty( $data['ciudad'] ) ) {
            $city = $data['ciudad'];
        } elseif ( ! empty( $data['localidad'] ) ) {
            $city = $data['localidad'];
        }

        if ( ! $city ) {
            return;
        }

        $term = term_exists( $city, 'q_ciudad' );
        if ( ! $term ) {
            $term = wp_insert_term( $city, 'q_ciudad' );
        }

        if ( ! is_wp_error( $term ) ) {
            wp_set_post_terms( $post_id, array( (int) $term['term_id'] ), 'q_ciudad', false );
        }
    }
}

