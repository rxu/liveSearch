<?php
/**
 *
 * @package livesearch
 * @copyright (c) 2014 alg
 * @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
 *
 */

namespace alg\livesearch\service;

/**
 * User topics and posts page use cases.
 */
class user_content_service
{
	/** @var search_policy */
	protected $policy;

	/** @var \alg\livesearch\repository\user_content_repository */
	protected $repository;

	/** @var \alg\livesearch\presenter\user_content_presenter */
	protected $presenter;

	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\pagination */
	protected $pagination;

	/** @var \phpbb\controller\helper */
	protected $controller_helper;

	/** @var \phpbb\event\dispatcher_interface */
	protected $dispatcher;

	/**
	 * Constructor
	 *
	 * @param search_policy											$policy
	 * @param \alg\livesearch\repository\user_content_repository		$repository
	 * @param \alg\livesearch\presenter\user_content_presenter		$presenter
	 * @param \phpbb\config\config									$config
	 * @param \phpbb\user											$user
	 * @param \phpbb\pagination										$pagination
	 * @param \phpbb\controller\helper								$controller_helper
	 * @param \phpbb\event\dispatcher_interface						$dispatcher
	 */
	public function __construct(search_policy $policy, \alg\livesearch\repository\user_content_repository $repository, \alg\livesearch\presenter\user_content_presenter $presenter, \phpbb\config\config $config, \phpbb\user $user, \phpbb\pagination $pagination, \phpbb\controller\helper $controller_helper, \phpbb\event\dispatcher_interface $dispatcher)
	{
		$this->policy = $policy;
		$this->repository = $repository;
		$this->presenter = $presenter;
		$this->config = $config;
		$this->user = $user;
		$this->pagination = $pagination;
		$this->controller_helper = $controller_helper;
		$this->dispatcher = $dispatcher;
	}

	/**
	 * Get data for the user topics page.
	 *
	 * @param int $forum_id
	 * @param int $topic_id
	 * @param int $author_id
	 * @param int $start
	 * @return array
	 */
	public function get_user_topics($forum_id, $topic_id, $author_id, $start)
	{
		$forum_id = (int) $forum_id;
		$topic_id = (int) $topic_id;
		$author_id = (int) $author_id;
		$start = max(0, (int) $start);

		$this->user->add_lang(array('search', 'viewtopic'));

		$excluded_forum_ids = $this->policy->get_author_excluded_forum_ids();
		$subforum_ids = $forum_id ? $this->repository->get_subforum_ids($forum_id) : array();

		$total_count = $this->repository->count_user_topics($author_id, $forum_id, $subforum_ids, $excluded_forum_ids);
		$username = $this->repository->get_username($author_id);

		$forum_data = ($forum_id && $this->policy->can_read_forum($forum_id)) ? $this->repository->get_forum($forum_id) : false;
		$forum_name = $forum_data ? $forum_data['forum_name'] : '';
		$forum_has_subforums = $forum_data ? ($forum_data['right_id'] - $forum_data['left_id'] > 1) : false;

		$per_page = max(1, (int) $this->config['topics_per_page']);
		$rows = array();

		if ($total_count)
		{
			$total_match_count = min($total_count, 1000);
			$rowset = $this->repository->find_user_topics($author_id, $forum_id, $subforum_ids, $excluded_forum_ids, $per_page, $start, (int) $this->user->data['user_id'], $total_match_count);

			/**
			* Modify the rowset data
			*
			* @event alg.livesearch.usertopics_modify_rowset
			* @var	array	rowset					Array with topics results data
			* @var	int 	total_match_count					Array with topics results data
			* @since 2.0.4
			*/
			$vars = array('rowset', 'total_match_count');
			extract($this->dispatcher->trigger_event('alg.livesearch.usertopics_modify_rowset', compact($vars)));

			foreach ($rowset as $row)
			{
				$rows[] = $this->presenter->topic_tpl_ary($row, $rowset);
			}
		}

		$u_search = $this->controller_helper->route('alg_livesearch_controller', array(
			'action'	=> 'usertopic',
			'forum'		=> $forum_id,
			'topic'		=> $topic_id,
			'user'		=> $author_id,
		));

		if ($forum_id)
		{
			$res_txt = sprintf($this->user->lang['LIVESEARCH_USERTOPIC_RESULT_IN_FORUM'], $username, $forum_name);
			if ($forum_has_subforums)
			{
				$res_txt .= $this->user->lang['LIVESEARCH_USERTOPIC_RESULT_IN_SUBFORUMS'];
			}
		}
		else
		{
			$res_txt = sprintf($this->user->lang['LIVESEARCH_USERTOPIC_RESULT'], $username);
		}

		$tpl_ary = array(
			'S_SHOW_TOPICS'		=> 1,
			'S_SEARCH_ACTION'	=> $u_search,
			'SEARCH_MATCHES'	=> $total_count == 0 ? '' : $this->user->lang('FOUND_SEARCH_MATCHES', $total_count),
			'SEARCH_MATCHES_TXT'	=> $res_txt,
			'PAGE_NUMBER'		=> $total_count == 0 ? 0 : $this->pagination->on_page($total_count, $per_page, $start),
			'TOTAL_MATCHES'		=> $total_count,
			'REPORTED_IMG'		=> $this->user->img('icon_topic_reported', 'TOPIC_REPORTED'),
			'UNAPPROVED_IMG'	=> $this->user->img('icon_topic_unapproved', 'TOPIC_UNAPPROVED'),
			'DELETED_IMG'		=> $this->user->img('icon_topic_deleted', 'TOPIC_DELETED'),
			'POLL_IMG'			=> $this->user->img('icon_topic_poll', 'TOPIC_POLL'),
			'LAST_POST_IMG'		=> $this->user->img('icon_topic_latest', 'VIEW_LATEST_POST'),
		);

		/**
		* Modify the topic matches data before it is assigned to the template
		*
		* @event alg.livesearch.modify_tpl_ary_livesearch_usertopics_matches
		* @var	array	tpl_ary		Template block array with topic data
		* @var	int start		Template block array with topic data
		* @var	int total_count		Template block array with topic data
		* @since 2.0.4
		*/
		$vars = array('tpl_ary', 'start', 'total_count');
		extract($this->dispatcher->trigger_event('alg.livesearch.modify_tpl_ary_livesearch_usertopics_matches', compact($vars)));

		return array(
			'total_count'	=> $total_count,
			'start'			=> $start,
			'per_page'		=> $per_page,
			'pagination_per_page'	=> max(1, (int) $this->config['posts_per_page']),
			'rows'			=> $rows,
			'u_search'		=> $u_search,
			'tpl_ary'		=> $tpl_ary,
		);
	}

	/**
	 * Get data for the user posts page.
	 *
	 * @param int $forum_id
	 * @param int $topic_id
	 * @param int $author_id
	 * @param int $start
	 * @return array
	 */
	public function get_user_posts($forum_id, $topic_id, $author_id, $start)
	{
		$forum_id = (int) $forum_id;
		$topic_id = (int) $topic_id;
		$author_id = (int) $author_id;
		$start = max(0, (int) $start);

		$this->user->add_lang('search');

		$excluded_forum_ids = $this->policy->get_author_excluded_forum_ids();
		$subforum_ids = $forum_id ? $this->repository->get_subforum_ids($forum_id) : array();

		$total_count = $this->repository->count_user_posts($author_id, $forum_id, $topic_id, $subforum_ids, $excluded_forum_ids);
		$username = $this->repository->get_username($author_id);

		$forum_data = ($forum_id && $this->policy->can_read_forum($forum_id)) ? $this->repository->get_forum($forum_id) : false;
		$forum_name = $forum_data ? $forum_data['forum_name'] : '';
		$forum_has_subforums = $forum_data ? ($forum_data['right_id'] - $forum_data['left_id'] > 1) : false;
		$topic_name = ($topic_id && $total_count) ? $this->repository->get_topic_title($topic_id) : '';

		$per_page = max(1, (int) $this->config['posts_per_page']);
		$rows = array();

		if ($total_count)
		{
			$total_match_count = min($total_count, 1000);
			$rowset = $this->repository->find_user_posts($author_id, $forum_id, $topic_id, $subforum_ids, $excluded_forum_ids, $per_page, $start, $total_match_count);

			/**
			* Modify the rowset of posts data
			*
			* @event alg.livesearch.userposts_modify_rowset
			* @var	array	rowset					Array with the search results data
			* @var	int 	total_match_count		The total number of search matches
			* @since 2.0.3
			* @changed 2.0.4 Added total_match_count
			*/
			$vars = array('rowset', 'total_match_count');
			extract($this->dispatcher->trigger_event('alg.livesearch.userposts_modify_rowset', compact($vars)));

			foreach ($rowset as $row)
			{
				$rows[] = array('tpl_ary' => $this->presenter->post_tpl_ary($row));
			}
		}

		$u_search = $this->controller_helper->route('alg_livesearch_controller', array(
			'action'	=> 'userpost',
			'forum'		=> $forum_id,
			'topic'		=> $topic_id,
			'user'		=> $author_id,
		));

		if ($topic_id)
		{
			$res_txt = sprintf($this->user->lang['LIVESEARCH_USERPOST_RESULT_IN_TOPIC'], $username, $topic_name, $forum_name);
		}
		else if ($forum_id)
		{
			$res_txt = sprintf($this->user->lang['LIVESEARCH_USERPOST_RESULT_IN_FORUM'], $username, $forum_name);
			if ($forum_has_subforums)
			{
				$res_txt .= $this->user->lang['LIVESEARCH_USERTOPIC_RESULT_IN_SUBFORUMS'];
			}
		}
		else
		{
			$res_txt = sprintf($this->user->lang['LIVESEARCH_USERPOST_RESULT'], $username);
		}

		$tpl_ary = array(
			'S_SHOW_TOPICS'		=> 0,
			'S_SEARCH_ACTION'	=> $u_search,
			'SEARCH_MATCHES'	=> $total_count == 0 ? '' : $this->user->lang('FOUND_SEARCH_MATCHES', $total_count),
			'SEARCH_MATCHES_TXT'	=> $res_txt,
			'PAGE_NUMBER'		=> $total_count == 0 ? 0 : $this->pagination->on_page($total_count, $per_page, $start),
			'TOTAL_MATCHES'		=> $total_count,
			'REPORTED_IMG'		=> $this->user->img('icon_topic_reported', 'TOPIC_REPORTED'),
			'UNAPPROVED_IMG'	=> $this->user->img('icon_topic_unapproved', 'TOPIC_UNAPPROVED'),
			'DELETED_IMG'		=> $this->user->img('icon_topic_deleted', 'TOPIC_DELETED'),
			'POLL_IMG'			=> $this->user->img('icon_topic_poll', 'TOPIC_POLL'),
			'LAST_POST_IMG'		=> $this->user->img('icon_topic_latest', 'VIEW_LATEST_POST'),
		);

		/**
		* Modify the topic matches data before it is assigned to the template
		*
		* @event alg.livesearch.modify_tpl_ary_livesearch_userposts_matches
		* @var	array	tpl_ary		Template block array with topic data
		* @var	int total_count		The total number of search matches
		* @since 2.0.4
		*/
		$vars = array('tpl_ary', 'total_count');
		extract($this->dispatcher->trigger_event('alg.livesearch.modify_tpl_ary_livesearch_userposts_matches', compact($vars)));

		return array(
			'total_count'	=> $total_count,
			'start'			=> $start,
			'per_page'		=> $per_page,
			'pagination_per_page'	=> max(1, (int) $this->config['posts_per_page']),
			'rows'			=> $rows,
			'u_search'		=> $u_search,
			'tpl_ary'		=> $tpl_ary,
		);
	}
}
