<?php
/**
 *
 * Live Search extension. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, alg
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace alg\livesearch\tests\functional;

/**
 * @group functional
 */
class acp_test extends \phpbb_functional_test_case
{
	static protected function setup_extensions()
	{
		return array('alg/livesearch');
	}

	/**
	 * Functional test classes share the installed board, so the settings
	 * changed by this test have to be restored for the following tests.
	 */
	protected function tearDown(): void
	{
		$db = $this->get_db();
		$db->sql_query('UPDATE ' . CONFIG_TABLE . "
			SET config_value = ''
			WHERE config_name = 'live_search_exclude_forums'");
		$db->sql_query('UPDATE ' . CONFIG_TABLE . "
			SET config_value = 1
			WHERE config_name = 'live_search_min_num_symblols_forum'");
		$this->purge_cache();

		parent::tearDown();
	}

	public function test_acp_module()
	{
		$this->login();
		$this->admin_login();

		$crawler = self::request('GET', "adm/index.php?sid={$this->sid}&i=-alg-livesearch-acp-acp_live_search_module&mode=live_search");
		$form = $crawler->selectButton('Submit')->form();
		$values = $form->getValues();
		$values['live_search_min_num_symblols_forum'] = 5;
		$values['live_search_exclude_forums'] = array(1, 2);
		$form->setValues($values);
		$crawler = self::submit($form);
		$this->assertStringContainsString($this->lang('CONFIG_UPDATED'), $crawler->filter('.successbox')->text());

		$db = $this->get_db();
		$result = $db->sql_query('SELECT config_value FROM ' . CONFIG_TABLE . " WHERE config_name = 'live_search_exclude_forums'");
		$this->assertSame('1,2', $db->sql_fetchfield('config_value'));
		$db->sql_freeresult($result);

		// Excluded forums are also hidden from the forum autocomplete.
		self::request('GET', 'livesearch/forum/0/0/0?q=' . rawurlencode('Your'), array(), false);
		$this->assertSame('[]', trim(self::get_content()));
	}
}
