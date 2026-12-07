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
 * Data access for autocomplete search endpoints.
 */
class search_repository
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \phpbb\content_visibility */
	protected $content_visibility;

	/** @var \phpbb\event\dispatcher_interface */
	protected $dispatcher;

	/** @var string */
	protected $groups_table;

	/**
	 * Constructor
	 *
	 * @param \phpbb\db\driver\driver_interface	$db					DBAL object
	 * @param \phpbb\content_visibility			$content_visibility	Content visibility object
	 * @param \phpbb\event\dispatcher_interface	$dispatcher			Event dispatcher object
	 * @param string							$groups_table		Groups table name
	 */
	public function __construct(\phpbb\db\driver\driver_interface $db, \phpbb\content_visibility $content_visibility, \phpbb\event\dispatcher_interface $dispatcher, $groups_table)
	{
		$this->db = $db;
		$this->content_visibility = $content_visibility;
		$this->dispatcher = $dispatcher;
		$this->groups_table = $groups_table;
	}

	/**
	 * Get profile fields that are shown as contact links.
	 *
	 * @return array
	 */
	public function get_profile_contact_fields()
	{
		$sql = 'SELECT field_name, field_contact_desc, field_contact_url
			FROM ' . PROFILE_FIELDS_TABLE . '
			WHERE field_is_contact = 1
				AND field_active = 1
				AND field_no_view = 0
			ORDER BY field_order';
		$result = $this->db->sql_query($sql);

		$fields = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$fields[] = $row;
		}
		$this->db->sql_freeresult($result);

		return $fields;
	}

	/**
	 * Find forums by name.
	 *
	 * @param string $q					Uppercased search query
	 * @param array $readable_forum_ids	Forum ids the user may read
	 * @param int $limit				Maximum number of results
	 * @return array
	 */
	public function find_forums($q, array $readable_forum_ids, $limit)
	{
		if (!sizeof($readable_forum_ids))
		{
			return array();
		}

		$sql = 'SELECT f.forum_id, f.forum_name, pf.forum_name AS forum_parent_name
			FROM ' . FORUMS_TABLE . ' f
			LEFT JOIN ' . FORUMS_TABLE . ' pf ON f.parent_id = pf.forum_id
			WHERE UPPER(f.forum_name) ' . $this->db->sql_like_expression($this->db->get_any_char() . $q . $this->db->get_any_char()) . '
				AND ' . $this->db->sql_in_set('f.forum_id', $readable_forum_ids) . '
			ORDER BY CASE WHEN UPPER(f.forum_name) ' . $this->db->sql_like_expression($q . $this->db->get_any_char()) . ' THEN 0 ELSE 1 END, f.forum_name';
		$result = $this->db->sql_query_limit($sql, $limit);

		$rows = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rows[] = $row;
		}
		$this->db->sql_freeresult($result);

		return $rows;
	}

	/**
	 * Find topics by title.
	 *
	 * @param string $q						Uppercased search query
	 * @param array $excluded_forum_ids		Forum ids to exclude
	 * @param int $limit					Maximum number of results
	 * @return array
	 */
	public function find_topics($q, array $excluded_forum_ids, $limit)
	{
		$visibility_sql = $this->content_visibility->get_global_visibility_sql('topic', $excluded_forum_ids, 't.');

		$sql_array = array(
			'SELECT'	=> 't.topic_id, t.topic_title, t.forum_id, f.forum_name',
			'FROM'		=> array(TOPICS_TABLE => 't'),
			'LEFT_JOIN'	=> array(
				array(
					'FROM'	=> array(FORUMS_TABLE => 'f'),
					'ON'	=> 'f.forum_id = t.forum_id',
				),
			),
			'WHERE'		=> 't.topic_status <> ' . ITEM_MOVED
				. ' AND ' . $visibility_sql
				. ' AND UPPER(t.topic_title) ' . $this->db->sql_like_expression($this->db->get_any_char() . $q . $this->db->get_any_char()),
			'ORDER_BY'	=> 'CASE WHEN UPPER(t.topic_title) ' . $this->db->sql_like_expression($q . $this->db->get_any_char()) . ' THEN 0 ELSE 1 END, t.topic_title',
		);

		/**
		* Event to modify the SQL query before the topics data is retrieved
		*
		* @event alg.livesearch.sql_livesearch_topics
		* @var	array	sql_array		The SQL array
		* @since 2.0.4
		*/
		$vars = array('sql_array');
		extract($this->dispatcher->trigger_event('alg.livesearch.sql_livesearch_topics', compact($vars)));

		$result = $this->db->sql_query_limit($this->db->sql_build_query('SELECT', $sql_array), $limit);

		$rowset = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rowset[(int) $row['topic_id']] = $row;
		}
		$this->db->sql_freeresult($result);

		return $rowset;
	}

	/**
	 * Find users whose username starts with the query.
	 *
	 * @param string $q					Cleaned lowercase query
	 * @param array $contact_fields		Profile contact fields
	 * @param int $limit				Maximum number of results
	 * @return array
	 */
	public function find_users($q, array $contact_fields, $limit)
	{
		$fields_list = '';
		foreach ($contact_fields as $contact)
		{
			$fields_list .= ', pf_' . $contact['field_name'];
		}

		$sql = 'SELECT u.user_id, u.username, u.user_allow_pm, u.user_allow_viewemail, u.user_type,
					u.user_inactive_reason, u.user_jabber, u.user_email' . $fields_list . '
			FROM ' . USERS_TABLE . ' u
			LEFT JOIN ' . PROFILE_FIELDS_DATA_TABLE . ' pf ON u.user_id = pf.user_id
			WHERE u.user_type IN (' . USER_NORMAL . ', ' . USER_FOUNDER . ')
				AND u.username_clean ' . $this->db->sql_like_expression($q . $this->db->get_any_char()) . '
			ORDER BY u.username_clean';
		$result = $this->db->sql_query_limit($sql, $limit);

		$rows = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rows[] = $row;
		}
		$this->db->sql_freeresult($result);

		return $rows;
	}

	/**
	 * Get all groups.
	 *
	 * @return array
	 */
	public function get_groups()
	{
		$sql = 'SELECT group_id, group_name, group_type FROM ' . $this->groups_table . '
			ORDER BY group_type DESC, group_name ASC';
		$result = $this->db->sql_query($sql);

		$rows = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rows[] = $row;
		}
		$this->db->sql_freeresult($result);

		return $rows;
	}
}
