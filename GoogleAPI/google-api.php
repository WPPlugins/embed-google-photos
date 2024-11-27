<?php
// ABS PATH
if (!defined('ABSPATH')) {exit;}
class GooglePhotosAPI
{

    /**
     * Initialize the class
     */

    public function __construct()
    {
        add_action('wp_ajax_bpgpb_retrieve_access_token', [$this, 'bpgpb_retrieve_access_token']);
        add_action('wp_ajax_bpgpb_get_access_token', [$this, 'get_access_token']);
        add_action('wp_ajax_nopriv_bpgpb_get_access_token', [$this, 'get_access_token']);
        add_action('wp_ajax_retrieve_refresh_token', [$this, 'retrieve_refresh_token']);
    }

     public function retrieve_refresh_token()
{
    // Verify nonce
    if (
        !isset($_POST['nonce']) || 
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wp_rest')
    ) {
        wp_send_json_error('Invalid request');
    }

    // Sanitize and validate inputs
    $client_id = isset($_POST['client_id']) ? sanitize_text_field(wp_unslash($_POST['client_id'])) : '';
    $client_secret = isset($_POST['client_secret']) ? sanitize_text_field(wp_unslash($_POST['client_secret'])) : '';
    $refresh_token = isset($_POST['refresh_token']) ? sanitize_text_field(wp_unslash($_POST['refresh_token'])) : '';
    $save = isset($_POST['save']) ? filter_var(wp_unslash($_POST['save']), FILTER_VALIDATE_BOOLEAN) : false;

    // Validate required fields
    if (empty($client_id) || empty($client_secret) || empty($refresh_token)) {
        wp_send_json_error('Missing required data');
    }

    $data = compact('client_id', 'client_secret', 'refresh_token');

    if (!$save && ($saved_data = get_option('bpgpb_auth_info'))) {
        wp_send_json_success($saved_data);
    }

    $response = wp_remote_post('https://oauth2.googleapis.com/token', [
        'method' => 'POST',
        'body'   => [
            'client_id'     => $client_id,
            'client_secret' => $client_secret,
            'refresh_token' => $refresh_token,
            'grant_type'    => 'refresh_token',
        ],
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error('API request failed: ' . $response->get_error_message());
    }

    $response_body = wp_remote_retrieve_body($response);
    $response_data = json_decode($response_body, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        wp_send_json_error('Invalid API response');
    }

    // Save options and transient
    update_option('bpgpb_auth_info', $data);
    update_option('bpgpb-google-photos', wp_json_encode($response_data));
    set_transient('bpgpb_expireTime', time() + 3500);

    wp_send_json_success($response_data);
}



     public function get_access_token()
{
    // Verify nonce
    if (
        !isset($_POST['nonce']) || 
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wp_ajax')
    ) {
        wp_send_json_error('Invalid request');
    }

    // Check if un-authorizing
    $is_un_authorizing = isset($_POST['un_authorize']) ? true : false;

    if ($is_un_authorizing) {
        $response = [];
    } else {
        $access_token  = isset($_POST['access_token']) ? sanitize_text_field(wp_unslash($_POST['access_token'])) : '';
        $refresh_token = isset($_POST['refresh_token']) ? sanitize_text_field(wp_unslash($_POST['refresh_token'])) : '';

        if ($access_token) {
            $response = [
                'access_token'  => $access_token,
                'refresh_token' => $refresh_token,
            ];
        } else {
            $state = isset($_POST['state']) ? sanitize_text_field(wp_unslash($_POST['state'])) : '';

            $response = wp_remote_get("https://api.bplugins.com/wp-json/google-photos/v1/get-token?state=$state");
            $response = json_decode(wp_remote_retrieve_body($response), true);
        }
    }

    // Save options and transient
    update_option('bpgpb-google-photos', wp_json_encode($response));
    set_transient('bpgpb_expireTime', 3500, 3500);
    wp_send_json_success($response);
}


     public function bpgpb_retrieve_access_token()
{
    // Verify nonce
    if (
        !isset($_POST['nonce']) || 
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wp_rest')
    ) {
        wp_send_json_error('Invalid request');
    }

    $token = json_decode(get_option('bpgpb-google-photos'), true);
    $is_valid = get_transient('bpgpb_expireTime');

    if ($is_valid) {
        wp_send_json_success($token);
    }

    if (isset($token['refresh_token'])) {
        $response = wp_remote_get("https://api.bplugins.com/wp-json/google-photos/v1/refresh-token?refresh_token=" . urlencode($token['refresh_token']) . '&time=' . time());
        $new_token = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($new_token['access_token'])) {
            $token['access_token'] = $new_token['access_token'];

            update_option('bpgpb-google-photos', wp_json_encode($token));
            set_transient('bpgpb_expireTime', time() + 3500);
        }

        wp_send_json_success($token);
    }

    wp_send_json_error('No valid token found');
}


}
new GooglePhotosAPI();

