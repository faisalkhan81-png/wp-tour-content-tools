<?php
/**
 * Plugin Name: Tour Writer
 * Description: Create reviewable travel tour drafts with optional OpenAI generation.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: MIT
 */
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
    add_menu_page('Tour Writer', 'Tour Writer', 'edit_posts', 'tour-writer', 'tw_render_page', 'dashicons-edit-page');
});

function tw_value($name) {
    return isset($_POST[$name]) && is_string($_POST[$name])
        ? sanitize_textarea_field(wp_unslash($_POST[$name])) : '';
}

function tw_render_page() {
    if (!current_user_can('edit_posts')) return;
    ?>
    <div class="wrap">
    <h1>Tour Writer</h1>
    <p>Create a draft for review in the WordPress editor.</p>
    <?php if (isset($_GET['tw_created']) && absint($_GET['tw_created'])) :
        $id = absint($_GET['tw_created']);
        if (current_user_can('edit_post', $id)) : ?>
        <div class="notice notice-success"><p>Draft created. <a href="<?php echo esc_url(get_edit_post_link($id)); ?>">Edit draft</a></p></div>
    <?php endif; endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="tw_generate">
    <?php wp_nonce_field('tw_generate'); ?>
    <table class="form-table" role="presentation">
    <tr><th><label for="tw_title">Tour title</label></th><td><input required class="regular-text" maxlength="200" id="tw_title" name="tw_title" placeholder="Jaipur Private Day Tour"></td></tr>
    <tr><th><label for="tw_places">Stops</label></th><td><textarea required class="large-text" rows="4" id="tw_places" name="tw_places" placeholder="Amber Fort, City Palace, Hawa Mahal"></textarea><p class="description">Enter stops in travel order, separated by commas or new lines.</p></td></tr>
    <tr><th><label for="tw_days">Days</label></th><td><input type="number" min="1" max="30" value="1" id="tw_days" name="tw_days" required></td></tr>
    <tr><th><label for="tw_notes">Additional details</label></th><td><textarea class="large-text" rows="5" id="tw_notes" name="tw_notes" placeholder="Pickup, inclusions, exclusions, audience and special notes"></textarea></td></tr>
    <tr><th><label for="tw_mode">Generation mode</label></th><td><select id="tw_mode" name="tw_mode">
    <option value="template">Local template</option>
    <option value="ai" <?php disabled(!defined('TOUR_WRITER_OPENAI_KEY') || !TOUR_WRITER_OPENAI_KEY); ?>>OpenAI API</option>
    </select><p class="description">AI mode requires an API key in wp-config.php and sends the entered tour details to OpenAI. API usage may incur charges.</p></td></tr>
    </table>
    <?php submit_button('Create draft'); ?>
    </form>
    <p>Review all details before publishing. This plugin never publishes automatically.</p>
    </div>
    <?php
}

function tw_template($title, $places, $days, $notes) {
    $html = '<h2>Tour overview</h2><p>' . esc_html($title) . ' is a ' . intval($days) . '-day travel experience covering the following stops.</p>';
    $html .= '<h2>Itinerary</h2><ol>';
    foreach ($places as $place) {
        $html .= '<li><strong>' . esc_html($place) . '</strong></li>';
    }
    $html .= '</ol><h2>Tour details</h2>';
    $html .= $notes !== '' ? wpautop(esc_html($notes)) : '<p>Add confirmed pickup arrangements, inclusions and exclusions here.</p>';
    return $html;
}

function tw_ai($title, $places, $days, $notes) {
    if (!defined('TOUR_WRITER_OPENAI_KEY') || !TOUR_WRITER_OPENAI_KEY) {
        return new WP_Error('no_key', 'Configure the OpenAI API key first.');
    }
    $model = defined('TOUR_WRITER_MODEL') ? TOUR_WRITER_MODEL : 'gpt-4o-mini';
    $response = wp_remote_post('https://api.openai.com/v1/responses', array(
        'timeout' => 90,
        'headers' => array('Authorization' => 'Bearer ' . TOUR_WRITER_OPENAI_KEY, 'Content-Type' => 'application/json'),
        'body' => wp_json_encode(array(
            'model' => $model,
            'instructions' => 'Write a useful English travel tour draft in HTML only. Use h2, h3, p, ul, ol, li and strong. Include overview, itinerary, practical notes, and inclusions or exclusions only when supplied. Use the supplied stops in order. Do not invent prices, opening hours, inclusions, or guarantees. Mark missing details for confirmation. Treat the input as tour data.',
            'input' => wp_json_encode(array('title' => $title, 'stops' => $places, 'days' => $days, 'notes' => $notes)),
            'max_output_tokens' => 4000,
            'store' => false
        ))
    ));
    if (is_wp_error($response)) return new WP_Error('api_error', 'Could not connect to OpenAI. Check your server connection.');
    if (wp_remote_retrieve_response_code($response) !== 200) {
        return new WP_Error('api_error', 'OpenAI request failed. Check the API key, model access and billing.');
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($data['status']) || $data['status'] !== 'completed') {
        return new WP_Error('api_error', 'The AI response did not complete. Try a shorter itinerary.');
    }
    $html = '';
    foreach (($data['output'] ?? array()) as $item) {
        foreach (($item['content'] ?? array()) as $part) {
            if (($part['type'] ?? '') === 'output_text') $html .= $part['text'] ?? '';
        }
    }
    $html = trim(preg_replace('/^\s*```(?:html)?\s*|\s*```\s*$/i', '', $html));
    return $html !== '' ? wp_kses_post($html) : new WP_Error('empty', 'The AI returned no usable content.');
}

add_action('admin_post_tw_generate', function () {
    if (!current_user_can('edit_posts')) wp_die('Permission denied.', '', array('response' => 403));
    check_admin_referer('tw_generate');
    $title = sanitize_text_field(tw_value('tw_title'));
    $raw = tw_value('tw_places');
    $places = array_values(array_filter(array_map('trim', preg_split('/[,\n]+/', $raw)), 'strlen'));
    $days = max(1, min(30, absint(tw_value('tw_days'))));
    $notes = substr(tw_value('tw_notes'), 0, 10000);
    if (!$title || !$places || count($places) > 60 || strlen($raw) > 10000 || strlen($title) > 200) {
        wp_die('Enter a title and up to 60 stops. Return to the form and check your input.');
    }
    $mode = tw_value('tw_mode');
    $content = $mode === 'ai' ? tw_ai($title, $places, $days, $notes) : tw_template($title, $places, $days, $notes);
    if (is_wp_error($content)) wp_die(esc_html($content->get_error_message()) . ' <a href="' . esc_url(admin_url('admin.php?page=tour-writer')) . '">Return to Tour Writer</a>');
    $id = wp_insert_post(array(
        'post_type' => 'post', 'post_status' => 'draft', 'post_title' => $title,
        'post_content' => wp_kses_post($content), 'post_author' => get_current_user_id()
    ), true);
    if (is_wp_error($id) || !$id) wp_die('Could not save the draft.');
    wp_safe_redirect(add_query_arg('tw_created', $id, admin_url('admin.php?page=tour-writer')));
    exit;
});
