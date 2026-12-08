<?php
/**
 *
 * Live Search extension. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, alg
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace alg\livesearch\tests\unit;

/**
 * @group unit
 */
class security_test extends \phpbb_test_case
{
	/**
	* @return string
	*/
	protected function get_ext_path()
	{
		return dirname(dirname(__DIR__));
	}

	public function test_autocomplete_does_not_decode_percent_sequences()
	{
		$js = file_get_contents($this->get_ext_path() . '/styles/all/template/jquery.autocomplete.js');

		$this->assertStringNotContainsString('unescape(', $js);
		$this->assertStringNotContainsString('console.log(', $js);
	}

	public function test_live_search_js_has_no_prototype_patch_or_debug_output()
	{
		$js = file_get_contents($this->get_ext_path() . '/styles/all/template/live_search.js');

		$this->assertStringNotContainsString('Array.prototype.clone', $js);
		$this->assertStringNotContainsString('console.log(', $js);
	}

	public function test_autocomplete_filters_remote_results_case_insensitively()
	{
		$js = file_get_contents($this->get_ext_path() . '/styles/all/template/jquery.autocomplete.js');

		$this->assertRegExp('/matchCase:\s*false/', $js);
		// A shorter prefix cache must not hide matches for a longer query.
		$this->assertRegExp('/matchSubset:\s*false/', $js);
	}

	public function test_autocomplete_renders_results_as_dom_nodes()
	{
		foreach (array(
			'/styles/all/template/jquery.autocomplete.js',
			'/adm/style/jquery.autocomplete.js',
		) as $path)
		{
			$js = file_get_contents($this->get_ext_path() . $path);

			// showResult() output must be appended as a node instead of being
			// concatenated into a HTML string or injected with .html().
			$this->assertStringNotContainsString("\$li = \$('<li>' +", $js);
			$this->assertStringContainsString('this.renderResult(result.value, result.data)', $js);
			$this->assertStringNotContainsString('.html($ul)', $js);
			$this->assertStringContainsString('document.createTextNode(decodeEntities(rendered))', $js);

			// The selected value must be decoded as a whole instead of the
			// &quot;-only workaround.
			$this->assertStringNotContainsString('.displayValue(value, data).replace(', $js);
			$this->assertStringContainsString('var displayValue = decodeEntities(this.displayValue(value, data));', $js);
		}
	}

	public function test_live_search_results_are_built_without_html_strings()
	{
		$js = file_get_contents($this->get_ext_path() . '/styles/all/template/live_search.js');

		$this->assertStringNotContainsString("'<span style=\"\">' + hilight", $js);
		$this->assertStringNotContainsString("'<strong>\$1</strong>'", $js);
		$this->assertStringNotContainsString('+ data[2] +', $js);
		$this->assertStringNotContainsString("var dd = '<dd>'", $js);
		$this->assertStringContainsString('document.createDocumentFragment', $js);
		$this->assertStringContainsString('$.Autocompleter.decodeEntities(item.value)', $js);
	}

	public function test_acp_live_search_results_are_built_without_html_strings()
	{
		$js = file_get_contents($this->get_ext_path() . '/adm/style/acp_live_search.js');

		$this->assertStringNotContainsString("'<span style=\"\">' + hilight", $js);
		$this->assertStringNotContainsString("var new_option = '<option", $js);
		$this->assertStringContainsString('document.createDocumentFragment', $js);
		$this->assertStringContainsString('$.Autocompleter.decodeEntities(item.value)', $js);
	}

	public function test_route_parameters_are_numeric()
	{
		$routing = file_get_contents($this->get_ext_path() . '/config/routing.yml');

		$this->assertRegExp('/forum:\s*\\\\d\+/', $routing);
		$this->assertRegExp('/topic:\s*\\\\d\+/', $routing);
		$this->assertRegExp('/user:\s*\\\\d\+/', $routing);
	}

	public function test_mcp_template_events_match_phpbb_core()
	{
		$event_dir = $this->get_ext_path() . '/styles/all/template/event';

		$this->assertFileExists($event_dir . '/mcp_topic_options_after.html');
		$this->assertFileExists($event_dir . '/mcp_move_destination_forum_after.html');
		$this->assertFileExists($event_dir . '/mcp_ban_fields_after.html');

		$this->assertFileNotExists($event_dir . '/mcp_find_topic_options_append.html');
		$this->assertFileNotExists($event_dir . '/mcp_find_forum_options_append.html');
		$this->assertFileNotExists($event_dir . '/mcp_move_destination_forum_append.html');
		$this->assertFileNotExists($event_dir . '/mcp_ban_username_prepend.html');
	}

	public function test_eye_plugin_assets_are_removed()
	{
		$this->assertDirectoryNotExists($this->get_ext_path() . '/styles/all/jquery.eye');
		$this->assertFileNotExists($this->get_ext_path() . '/styles/all/theme/images/show-hide.png');
	}
}
