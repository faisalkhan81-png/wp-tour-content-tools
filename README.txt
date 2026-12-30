Tour Writer 1.0.0

Install
1. In WordPress, go to Plugins > Add New > Upload Plugin.
2. Upload the ZIP, install and activate.
3. Open Tour Writer in the admin menu.
4. Enter a title, ordered stops, duration and confirmed details.
5. Create draft, review it in the editor and publish when ready.

Local template mode works without an API key. It creates a simple outline.

Optional OpenAI mode
Add the following to wp-config.php before the "stop editing" line:
define('TOUR_WRITER_OPENAI_KEY', 'YOUR_OPENAI_API_KEY');
Optionally set:
define('TOUR_WRITER_MODEL', 'gpt-4o-mini');

Use your own API key with access to the chosen model. API calls may incur charges. The entered tour details are sent to OpenAI only when AI mode is selected. Keep the key private.

The plugin creates standard WordPress post drafts. It does not automatically publish or integrate with custom tour post types. Review generated facts and formatting before publication.

License: MIT
