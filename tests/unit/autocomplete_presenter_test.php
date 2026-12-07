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

use alg\livesearch\presenter\autocomplete_presenter;

/**
 * @group unit
 */
class autocomplete_presenter_test extends \phpbb_test_case
{
	/**
	 * Build the presenter with a mocked language object and permissions.
	 *
	 * @param array $permissions
	 * @return autocomplete_presenter
	 */
	protected function get_presenter(array $permissions)
	{
		$language = $this->getMockBuilder('\phpbb\language\language')
			->disableOriginalConstructor()
			->getMock();
		$language->method('get_lang_array')->willReturn(array(
			'LIVE_SEARCH_GO_PROFILE'	=> 'Go to profile',
			'SEND_PRIVATE_MESSAGE'		=> 'Send private message',
			'SEND_EMAIL'				=> 'Send email',
			'JABBER'					=> 'Jabber',
		));

		$user = new \phpbb\user($language, '\phpbb\datetime');
		$user->data = array('user_id' => 2);

		$auth = $this->getMockBuilder('\phpbb\auth\auth')
			->disableOriginalConstructor()
			->getMock();
		$auth->method('acl_get')
			->willReturnCallback(function ($option) use ($permissions) {
				return !empty($permissions[$option]);
			});
		$auth->method('acl_gets')->willReturn(false);
		$auth->method('acl_getf_global')->willReturn(false);
		$auth->method('acl_get_list')->willReturn(array(2 => array('u_readpm' => 1)));

		$config = new \phpbb\config\config(array(
			'allow_privmsg'		=> 1,
			'board_email_form'	=> 1,
			'email_enable'		=> 1,
			'board_hide_emails'	=> 0,
		));

		return new autocomplete_presenter($config, $auth, $user, './', 'php');
	}

	public function test_contact_urls_use_plain_ampersands()
	{
		global $phpbb_dispatcher, $_SID, $_EXTRA_URL;

		$phpbb_dispatcher = new \phpbb_mock_event_dispatcher();
		$_SID = '';
		$_EXTRA_URL = array();

		$presenter = $this->get_presenter(array(
			'u_sendpm'		=> true,
			'u_sendemail'	=> true,
			'u_sendim'		=> true,
		));

		$row = array(
			'user_id'				=> 2,
			'username'				=> 'Admin',
			'user_allow_pm'			=> 1,
			'user_allow_viewemail'	=> 1,
			'user_type'				=> USER_NORMAL,
			'user_inactive_reason'	=> 0,
			'user_email'			=> 'admin@example.com',
			'user_jabber'			=> 'admin@example.com',
		);

		$result = $presenter->user_row($row, array(), 'user');

		$urls = array();
		foreach (array_slice($result, 2) as $contact)
		{
			$urls[$contact[0]] = $contact[2];
		}

		$this->assertSame(array('profile', 'pm', 'email', 'jabber'), array_keys($urls));
		$this->assertStringContainsString('mode=viewprofile&u=2', $urls['profile']);
		$this->assertStringContainsString('i=pm&mode=compose&u2', $urls['pm']);
		$this->assertStringContainsString('mode=email&u=2', $urls['email']);
		$this->assertStringContainsString('mode=contact&action=jabber&u=2', $urls['jabber']);
		$this->assertStringNotContainsString('&amp;', implode(' ', $urls));
	}
}
