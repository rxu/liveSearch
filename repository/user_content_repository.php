<?php
/**
 *
 * @package liveSearch
 * @copyright (c) 2014 alg
 * @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
 *
 */

namespace alg\liveSearch\repository;

/**
 * Data access for user topics and posts pages.
 */
class user_content_repository
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \phpbb\content_visibility */
	protected $content_visibility;

	/** @var \phpbb\event\dispatcher_interface */
	protected $dispatcher;

	/**
	 * Constructor
	 *
	 * @param \phpbb\db\driver\driver_interface	$db					DBAL object
	 * @param \phpbb\content_visibility			$content_visibility	Content visibility object
	 * @param \phpbb\event\dispatcher_interface	$dispatcher			Event dispatcher object
	 */
	public function __construct(\phpbb\db\driver\driver_interface $db, \phpbb\content_visibility $content_visibility, \phpbb\event\dispatcher_interface $dispatcher)
	{
		$this->db = $db;
		$this->content_visibility = $content_visibility;
		$this->dispatcher = $dispatcher;
	}

	/**
	 * Get a username by user id.
	 *
	 * @param int $user_id
	 * @return string
	 */
	public function get_username($user_id)
	{
		$user_id = (int) $user_id;
		if ($user_id <= 0)
		{
			return '';
		}

		$sql = 'SELECT username FROM ' . USERS_TABLE . ' WHERE user_id = ' . $user_id;
		$result = $this->db->sql_query($sql);
		$username = (string) $this->db->sql_fetchfield('username');
		$this->db->sql_freeresult($result);

		return $username;
	}

	/**
	 * Get forum name and nesting data.
	 *
	 * @param int $forum_id
	 * @return array|false
	 */
	public function get_forum($forum_id)
	{
		$forum_id = (int) $forum_id;
		if ($forum_id <= 0)
		{
			return false;
		}

		$sql = 'SELECT forum_name, left_id, right_id FROM ' . FORUMS_TABLE . ' WHERE forum_id = ' . $forum_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row;
	}

	/**
	 * Get a censored topic title.
	 *
	 * @param int $topic_id
	 * @return string
	 */
	public function get_topic_title($topic_id)
	{
		$topic_id = (int) $topic_id;
		if ($topic_id <= 0)
		{
			return '';
		}

		$sql = 'SELECT topic_title FROM ' . TOPICS_TABLE . ' WHERE topic_id = ' . $topic_id;
		$result = $this->db->sql_query($sql);
		$topic_title = (string) $this->db->sql_fetchfield('topic_title');
		$this->db->sql_freeresult($result);

		return censor_text($topic_title);
	}

	/**
	 * Get the forum id and all subforum ids.
	 *
	 * @param int $forum_id
	 * @return array
	 */
	public function get_subforum_ids($forum_id)
	{
		$forum_id = (int) $forum_id;
		if ($forum_id <= 0)
		{
			return array();
		}

		$sql = 'SELECT left_id, right_id FROM ' . FORUMS_TABLE . ' WHERE forum_id = ' . $forum_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$row)
		{
			return array();
		}

		$sql = 'SELECT forum_id FROM ' . FORUMS_TABLE . '
			WHERE left_id >= ' . (int) $row['left_id'] . '
				AND right_id <= ' . (int) $row['right_id'] . '
			ORDER BY left_id';
		$result = $this->db->sql_query($sql);

		$forum_ids = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$forum_ids[] = (int) $row['forum_id'];
		}
		$this->db->sql_freeresult($result);

		return $forum_ids;
	}

	/**
	 * Count user topics.
	 *
	 * @param int $author_id
	 * @param int $forum_id
	 * @param array $subforum_ids
	 * @param array $excluded_forum_ids
	 * @return int
	 */
	public function count_user_topics($author_id, $forum_id, array $subforum_ids, array $excluded_forum_ids)
	{
		$where = $this->build_topic_where($author_id, $forum_id, $subforum_ids, $excluded_forum_ids);

		$sql = 'SELECT COUNT(t.topic_id) AS total_count
			FROM ' . TOPICS_TABLE . ' t
			WHERE ' . $where;
		$result = $this->db->sql_query($sql);
		$total = (int) $this->db->sql_fetchfield('total_count');
		$this->db->sql_freeresult($result);

		return $total;
	}

	/**
	 * Find user topics.
	 *
	 * @param int $author_id
	 * @param int $forum_id
	 * @param array $subforum_ids
	 * @param array $excluded_forum_ids
	 * @param int $limit
	 * @param int $start
	 * @param int $user_id
	 * @param int $total_match_count
	 * @return array
	 */
	public function find_user_topics($author_id, $forum_id, array $subforum_ids, array $excluded_forum_ids, $limit, $start, $user_id, $total_match_count)
	{
		$where = $this->build_topic_where($author_id, $forum_id, $subforum_ids, $excluded_forum_ids);

		$sql_array = array(
			'SELECT'	=> 't.*, u.user_id, u.username, u.user_colour, f.forum_id, f.forum_name, tt.mark_time, ft.mark_time as f_mark_time',
			'FROM'		=> array(TOPICS_TABLE => 't'),
			'LEFT_JOIN'	=> array(
				array(
					'FROM'	=> array(FORUMS_TABLE => 'f'),
					'ON'	=> 'f.forum_id = t.forum_id',
				),
				array(
					'FROM'	=> array(TOPICS_TRACK_TABLE => 'tt'),
					'ON'	=> 'tt.user_id = ' . (int) $user_id . ' AND t.topic_id = tt.topic_id',
				),
				array(
					'FROM'	=> array(FORUMS_TRACK_TABLE => 'ft'),
					'ON'	=> 'ft.user_id = ' . (int) $user_id . ' AND ft.forum_id = f.forum_id',
				),
				array(
					'FROM'	=> array(USERS_TABLE => 'u'),
					'ON'	=> 't.topic_last_poster_id = u.user_id',
				),
			),
			'WHERE'		=> $where,
			'ORDER_BY'	=> 't.topic_last_post_time DESC',
		);

		/**
		* Event to modify the SQL query before the topics data is retrieved
		*
		* @event alg.livesearch.sql_livesearch_usertopics
		* @var	array	sql_array		The SQL array
		* @var	int	 total_match_count	The total number of search matches
		* @since 1.0.0
		* @changed 2.0.4 Added total_match_count
		*/
		$vars = array('sql_array', 'total_match_count');
		extract($this->dispatcher->trigger_event('alg.livesearch.sql_livesearch_usertopics', compact($vars)));

		$result = $this->db->sql_query_limit($this->db->sql_build_query('SELECT', $sql_array), $limit, $start);

		$rowset = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rowset[(int) $row['topic_id']] = $row;
		}
		$this->db->sql_freeresult($result);

		return $rowset;
	}

	/**
	 * Count user posts.
	 *
	 * @param int $author_id
	 * @param int $forum_id
	 * @param int $topic_id
	 * @param array $subforum_ids
	 * @param array $excluded_forum_ids
	 * @return int
	 */
	public function count_user_posts($author_id, $forum_id, $topic_id, array $subforum_ids, array $excluded_forum_ids)
	{
		$where = $this->build_post_where($author_id, $forum_id, $topic_id, $subforum_ids, $excluded_forum_ids);

		$sql = 'SELECT COUNT(p.post_id) AS total_count
			FROM ' . POSTS_TABLE . ' p
			LEFT JOIN ' . TOPICS_TABLE . ' t ON (p.topic_id = t.topic_id)
			WHERE ' . $where;
		$result = $this->db->sql_query($sql);
		$total = (int) $this->db->sql_fetchfield('total_count');
		$this->db->sql_freeresult($result);

		return $total;
	}

	/**
	 * Find user posts.
	 *
	 * @param int $author_id
	 * @param int $forum_id
	 * @param int $topic_id
	 * @param array $subforum_ids
	 * @param array $excluded_forum_ids
	 * @param int $limit
	 * @param int $start
	 * @param int $total_match_count
	 * @return array
	 */
	public function find_user_posts($author_id, $forum_id, $topic_id, array $subforum_ids, array $excluded_forum_ids, $limit, $start, $total_match_count)
	{
		$where = $this->build_post_where($author_id, $forum_id, $topic_id, $subforum_ids, $excluded_forum_ids);

		$sql_array = array(
			'SELECT'	=> 'p.*, f.forum_id, f.forum_name, t.*, u.username, u.username_clean, u.user_sig, u.user_sig_bbcode_uid, u.user_colour',
			'FROM'		=> array(POSTS_TABLE => 'p'),
			'LEFT_JOIN'	=> array(
				array(
					'FROM'	=> array(TOPICS_TABLE => 't'),
					'ON'	=> 'p.topic_id = t.topic_id',
				),
				array(
					'FROM'	=> array(FORUMS_TABLE => 'f'),
					'ON'	=> 'f.forum_id = p.forum_id',
				),
				array(
					'FROM'	=> array(USERS_TABLE => 'u'),
					'ON'	=> 'p.poster_id = u.user_id',
				),
			),
			'WHERE'		=> $where,
			'ORDER_BY'	=> 'p.post_time DESC',
		);

		/**
		* Event to modify the SQL query before the topics data is retrieved
		*
		* @event alg.livesearch.sql_livesearch_userposts
		* @var	array	sql_array		The SQL array
		* @var	int 	total_match_count		The total number of search matches
		* @since 1.0.0
		* @changed 2.0.4 Added total_match_count
		*/
		$vars = array('sql_array', 'total_match_count');
		extract($this->dispatcher->trigger_event('alg.livesearch.sql_livesearch_userposts', compact($vars)));

		$result = $this->db->sql_query_limit($this->db->sql_build_query('SELECT', $sql_array), $limit, $start);

		$rowset = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rowset[] = $row;
		}
		$this->db->sql_freeresult($result);

		return $rowset;
	}


	/**
	 * Build the WHERE clause for user topics.
	 *
	 * @param int $author_id
	 * @param int $forum_id
	 * @param array $subforum_ids
	 * @param array $excluded_forum_ids
	 * @return string
	 */
	protected function build_topic_where($author_id, $forum_id, array $subforum_ids, array $excluded_forum_ids)
	{
		$where = 't.topic_status <> ' . ITEM_MOVED . '
			AND ' . $this->content_visibility->get_global_visibility_sql('topic', $excluded_forum_ids, 't.') . '
			AND t.topic_poster = ' . (int) $author_id;

		if ($forum_id && !sizeof($subforum_ids))
		{
			$where .= ' AND 1 = 0';
		}
		else if ($forum_id)
		{
			$where .= ' AND ' . $this->db->sql_in_set('t.forum_id', $subforum_ids);
		}

		return $where;
	}

	/**
	 * Build the WHERE clause for user posts.
	 *
	 * @param int $author_id
	 * @param int $forum_id
	 * @param int $topic_id
	 * @param array $subforum_ids
	 * @param array $excluded_forum_ids
	 * @return string
	 */
	protected function build_post_where($author_id, $forum_id, $topic_id, array $subforum_ids, array $excluded_forum_ids)
	{
		$where = 't.topic_status <> ' . ITEM_MOVED . '
			AND ' . $this->content_visibility->get_global_visibility_sql('topic', $excluded_forum_ids, 't.') . '
			AND ' . $this->content_visibility->get_global_visibility_sql('post', $excluded_forum_ids, 'p.') . '
			AND p.poster_id = ' . (int) $author_id;

		if ($topic_id)
		{
			$where .= ' AND p.topic_id = ' . (int) $topic_id;
		}

		if ($forum_id && !sizeof($subforum_ids))
		{
			$where .= ' AND 1 = 0';
		}
		else if ($forum_id)
		{
			$where .= ' AND ' . $this->db->sql_in_set('t.forum_id', $subforum_ids);
		}

		return $where;
	}
}
