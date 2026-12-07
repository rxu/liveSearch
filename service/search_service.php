<?php
/**
 *
 * @package liveSearch
 * @copyright (c) 2014 alg
 * @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
 *
 */

namespace alg\liveSearch\service;

/**
 * Autocomplete search use cases.
 */
class search_service
{
	/** @var search_policy */
	protected $policy;

	/** @var \alg\liveSearch\repository\search_repository */
	protected $repository;

	/** @var \alg\liveSearch\presenter\autocomplete_presenter */
	protected $presenter;

	/** @var \phpbb\event\dispatcher_interface */
	protected $dispatcher;

	/** @var \phpbb\user */
	protected $user;

	/**
	 * Constructor
	 *
	 * @param search_policy										$policy
	 * @param \alg\liveSearch\repository\search_repository			$repository
	 * @param \alg\liveSearch\presenter\autocomplete_presenter		$presenter
	 * @param \phpbb\event\dispatcher_interface					$dispatcher
	 * @param \phpbb\user										$user
	 */
	public function __construct(search_policy $policy, \alg\liveSearch\repository\search_repository $repository, \alg\liveSearch\presenter\autocomplete_presenter $presenter, \phpbb\event\dispatcher_interface $dispatcher, \phpbb\user $user)
	{
		$this->policy = $policy;
		$this->repository = $repository;
		$this->presenter = $presenter;
		$this->dispatcher = $dispatcher;
		$this->user = $user;
	}

	/**
	 * Search forums.
	 *
	 * @param string $q
	 * @return array
	 */
	public function search_forums($q)
	{
		$rows = $this->repository->find_forums(
			$q,
			$this->policy->get_readable_forum_ids(),
			$this->policy->get_limit('forum')
		);

		$results = array();
		foreach ($rows as $row)
		{
			$results[] = $this->presenter->forum_row($row);
		}

		return $results;
	}

	/**
	 * Search topics.
	 *
	 * @param string $q
	 * @return array
	 */
	public function search_topics($q)
	{
		$rowset = $this->repository->find_topics(
			$q,
			$this->policy->get_excluded_forum_ids(),
			$this->policy->get_limit('topic')
		);

		/**
		* Modify the rowset data
		*
		* @event alg.livesearch.topics_modify_rowset
		* @var	array	rowset		Array with topics results data
		* @since 2.0.4
		*/
		$vars = array('rowset');
		extract($this->dispatcher->trigger_event('alg.livesearch.topics_modify_rowset', compact($vars)));

		$results = array();
		foreach ($rowset as $row)
		{
			$results[] = $this->presenter->topic_row($row);
		}

		return $results;
	}

	/**
	 * Search users.
	 *
	 * @param string $q
	 * @param string $mode
	 * @return array
	 */
	public function search_users($q, $mode)
	{
		$q_clean = utf8_clean_string($q);
		if ($q_clean === '')
		{
			return array();
		}

		$this->user->add_lang('memberlist');

		$contact_fields = $this->repository->get_profile_contact_fields();
		$rows = $this->repository->find_users($q_clean, $contact_fields, $this->policy->get_limit('user'));

		$results = array();
		foreach ($rows as $row)
		{
			$results[] = $this->presenter->user_row($row, $contact_fields, $mode);
		}

		return $results;
	}

	/**
	 * Search groups.
	 *
	 * @param string $q
	 * @return array
	 */
	public function search_groups($q)
	{
		$limit = $this->policy->get_limit('group');
		$results = array();

		foreach ($this->repository->get_groups() as $row)
		{
			$result = $this->presenter->group_row($row);
			if (strpos(utf8_strtoupper($result[0]), $q) === 0)
			{
				$results[] = $result;
				if (sizeof($results) >= $limit)
				{
					break;
				}
			}
		}

		return $results;
	}
}
