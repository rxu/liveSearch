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

use alg\livesearch\service\search_service;

/**
 * @group unit
 */
class search_service_test extends \phpbb_test_case
{
	/**
	 * Build mocks and the service under test.
	 *
	 * @param array $repository_methods
	 * @param array $presenter_methods
	 * @return array [service, policy, repository, presenter, dispatcher]
	 */
	protected function get_service(array $repository_methods, array $presenter_methods)
	{
		$policy = $this->getMockBuilder('\alg\livesearch\service\search_policy')
			->disableOriginalConstructor()
			->getMock();
		$policy->method('get_visible_forum_ids')->willReturn(array(1, 2));
		$policy->method('get_excluded_forum_ids')->willReturn(array(2));
		$policy->method('get_limit')->willReturn(2);

		$repository = $this->getMockBuilder('\alg\livesearch\repository\search_repository')
			->disableOriginalConstructor()
			->getMock();
		foreach ($repository_methods as $method => $return)
		{
			$repository->method($method)->willReturn($return);
		}

		$presenter = $this->getMockBuilder('\alg\livesearch\presenter\autocomplete_presenter')
			->disableOriginalConstructor()
			->getMock();
		foreach ($presenter_methods as $method => $callback)
		{
			$presenter->method($method)->willReturnCallback($callback);
		}

		$dispatcher = $this->getMockBuilder('\phpbb\event\dispatcher_interface')
			->disableOriginalConstructor()
			->getMock();
		$dispatcher->method('trigger_event')->willReturnArgument(1);

		$user = $this->getMockBuilder('\phpbb\user')
			->disableOriginalConstructor()
			->getMock();

		$service = new search_service($policy, $repository, $presenter, $dispatcher, $user);

		return array($service, $policy, $repository, $presenter, $dispatcher);
	}

	public function test_search_forums()
	{
		list($service) = $this->get_service(
			array('find_forums' => array(array('forum_id' => 1, 'forum_name' => 'Forum'))),
			array('forum_row' => function ($row) {
				return array($row['forum_name'], (string) $row['forum_id']);
			})
		);

		$this->assertSame(array(array('Forum', '1')), $service->search_forums('FO'));
	}

	public function test_search_forums_is_limited_to_allowed_ids()
	{
		list($service, , $repository) = $this->get_service(array(), array());

		$repository->expects($this->once())
			->method('find_forums')
			->with('FO', array(1), 2)
			->willReturn(array());

		$this->assertSame(array(), $service->search_forums('FO', array(1, 4)));
	}

	public function test_search_topics()
	{
		list($service) = $this->get_service(
			array('find_topics' => array(5 => array('topic_id' => 5, 'topic_title' => 'Topic', 'forum_id' => 1, 'forum_name' => 'Forum'))),
			array('topic_row' => function ($row) {
				return array($row['topic_title'], (string) $row['topic_id']);
			})
		);

		$this->assertSame(array(array('Topic', '5')), $service->search_topics('TO'));
	}

	public function test_search_groups_filters_and_limits()
	{
		list($service) = $this->get_service(
			array('get_groups' => array(
				array('group_id' => 1, 'group_name' => 'Admin', 'group_type' => GROUP_SPECIAL),
				array('group_id' => 2, 'group_name' => 'Admins', 'group_type' => GROUP_SPECIAL),
				array('group_id' => 3, 'group_name' => 'Other', 'group_type' => GROUP_SPECIAL),
			)),
			array('group_row' => function ($row) {
				return array($row['group_name'], (string) $row['group_id']);
			})
		);

		$this->assertSame(array(array('Admin', '1'), array('Admins', '2')), $service->search_groups('AD'));
	}
}
