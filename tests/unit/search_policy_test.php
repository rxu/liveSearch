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

use alg\livesearch\service\search_policy;

/**
 * @group unit
 */
class search_policy_test extends \phpbb_test_case
{
	/**
	 * Build the policy with mocked auth and user objects.
	 *
	 * @param array $config
	 * @param array $permissions
	 * @param array $acl_getf
	 * @param int $user_id
	 * @param array $locked_forums
	 * @return search_policy
	 */
	protected function get_policy(array $config, array $permissions = array(), array $acl_getf = array(), $user_id = 2, array $locked_forums = array())
	{
		$auth = $this->getMockBuilder('\phpbb\auth\auth')
			->disableOriginalConstructor()
			->getMock();
		$auth->method('acl_get')
			->willReturnCallback(function ($option) use ($permissions) {
				return !empty($permissions[$option]);
			});
		$auth->method('acl_getf')
			->willReturnCallback(function ($option) use ($acl_getf) {
				return isset($acl_getf[$option]) ? $acl_getf[$option] : array();
			});

		$user = $this->getMockBuilder('\phpbb\user')
			->disableOriginalConstructor()
			->getMock();
		$user->data = array('user_id' => $user_id);
		$user->method('get_passworded_forums')->willReturn($locked_forums);

		return new search_policy(new \phpbb\config\config($config), $auth, $user);
	}

	public function test_guest_access_disabled()
	{
		$policy = $this->get_policy(array(
			'live_search_show_for_guest'	=> 0,
			'live_search_on_off_forum'		=> 1,
			'live_search_on_off_topic'		=> 1,
			'live_search_on_off_user'		=> 1,
			'live_search_on_off_acp'		=> 1,
		), array('u_search' => true, 'a_' => true), array(), ANONYMOUS);

		$this->assertFalse($policy->is_allowed('forum'));
		$this->assertFalse($policy->is_allowed('topic'));
		$this->assertFalse($policy->is_allowed('user'));
		$this->assertFalse($policy->is_allowed('group'));
	}

	public function test_action_switches_and_permissions()
	{
		$policy = $this->get_policy(array(
			'live_search_show_for_guest'	=> 1,
			'live_search_on_off_forum'		=> 1,
			'live_search_on_off_topic'		=> 0,
			'live_search_on_off_user'		=> 1,
			'live_search_on_off_acp'		=> 0,
		), array('u_search' => true), array(), 2);

		$this->assertTrue($policy->is_allowed('forum'));
		$this->assertFalse($policy->is_allowed('topic'));
		$this->assertTrue($policy->is_allowed('user'));
		$this->assertFalse($policy->is_allowed('group'));

		$policy = $this->get_policy(array(
			'live_search_show_for_guest'	=> 1,
			'live_search_on_off_forum'		=> 1,
			'live_search_on_off_topic'		=> 1,
			'live_search_on_off_user'		=> 1,
			'live_search_on_off_acp'		=> 1,
		), array('u_search' => true, 'u_sendpm' => true, 'a_' => true), array(), 2);

		$this->assertTrue($policy->is_allowed('topic'));
		$this->assertTrue($policy->is_allowed('userpm'));
		$this->assertTrue($policy->is_allowed('group'));
	}

	public function test_limits_and_min_chars()
	{
		$policy = $this->get_policy(array(
			'live_search_min_num_symblols_forum'	=> 2,
			'live_search_min_num_symblols_topic'	=> 3,
			'live_search_min_num_symblols_user'		=> 4,
			'live_search_min_num_symblols_acp_group'	=> 5,
			'live_search_max_items_to_show_forum'	=> 10,
			'live_search_max_items_to_show_topic'	=> 11,
			'live_search_max_items_to_show_user'	=> 12,
			'live_search_max_items_to_show_acp'		=> 13,
		), array('u_search' => true), array(), 2);

		$this->assertSame(2, $policy->get_min_chars('forum'));
		$this->assertSame(3, $policy->get_min_chars('topic'));
		$this->assertSame(4, $policy->get_min_chars('user'));
		$this->assertSame(5, $policy->get_min_chars('group'));
		$this->assertSame(10, $policy->get_limit('forum'));
		$this->assertSame(11, $policy->get_limit('topic'));
		$this->assertSame(12, $policy->get_limit('user'));
		$this->assertSame(13, $policy->get_limit('group'));

		$this->assertFalse($policy->is_query_valid('forum', 'a'));
		$this->assertTrue($policy->is_query_valid('forum', 'ab'));
		$this->assertTrue($policy->is_query_valid('usertopic', ''));
	}

	public function test_excluded_and_readable_forums()
	{
		$policy = $this->get_policy(array(
			'live_search_exclude_forums' => '3, 4, abc',
		), array(), array(
			'!f_read'	=> array(2 => array('forum_id' => 2), 5 => array('forum_id' => 5)),
			'!f_search'	=> array(7 => array('forum_id' => 7)),
			'f_read'	=> array(1 => array('forum_id' => 1), 2 => array('forum_id' => 2), 3 => array('forum_id' => 3), 6 => array('forum_id' => 6)),
		), 2, array(6));

		$this->assertSame(array(2, 5, 7, 3, 4, 6), $policy->get_excluded_forum_ids());
		$this->assertSame(array(2, 5, 3, 4, 6), $policy->get_author_excluded_forum_ids());
		$this->assertSame(array(1, 2, 3, 6), $policy->get_readable_forum_ids());
		$this->assertSame(array(1, 2), $policy->get_visible_forum_ids());
	}
}
