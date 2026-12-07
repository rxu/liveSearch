<?php
/**
*
 * @package livesearch
 * @copyright (c) 2014 Alg
* @license http://opensource.org/licenses/gpl-license.php GNU Public License
*
*/

namespace alg\liveSearch\controller;

class liveSearch_ajax_handler
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \phpbb\template\template */
	protected $template;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\cache\service */
	protected $cache;

	/** @var string phpBB root path */
	protected $phpbb_root_path;

	/** @var string PHP extension */
	protected $php_ext;

	/** @var \phpbb\request\request_interface */
	protected $request;

	/** @var \phpbb\pagination */
	protected $pagination;

	/** @var \phpbb\content_visibility */
	protected $content_visibility;

	/** @var \phpbb\event\dispatcher_interface */
	protected $dispatcher;

	/** @var string */
	protected $groups_table;

	/**
	* Constructor
	* @param \phpbb\config\config                  $config              Config object
	* @param \phpbb\db\driver\driver_interface     $db                  DBAL object
	* @param \phpbb\auth\auth                      $auth                Auth object
	* @param \phpbb\template\template              $template            Template object
	* @param \phpbb\user                           $user                User object
	* @param \phpbb\cache\service                  $cache               Cache object
	* @param string                                $phpbb_root_path     phpBB root path
	* @param string                                $php_ext             PHP extension
	* @param \phpbb\request\request_interface      $request             Request object
	* @param \phpbb\pagination                     $pagination          Pagination object
	* @param \phpbb\content_visibility             $content_visibility  Content visibility object
	* @param \phpbb\event\dispatcher_interface     $dispatcher          Event dispatcher object
	* @param string                                $groups_table        Groups table name
	* @access public
	*/

	public function __construct(\phpbb\config\config $config, \phpbb\db\driver\driver_interface $db, \phpbb\auth\auth $auth, \phpbb\template\template $template, \phpbb\user $user, \phpbb\cache\service $cache, $phpbb_root_path, $php_ext, \phpbb\request\request_interface $request, \phpbb\pagination $pagination, \phpbb\content_visibility $content_visibility, \phpbb\event\dispatcher_interface $dispatcher, $groups_table)
	{
		$this->config = $config;
		$this->db = $db;
		$this->auth = $auth;
		$this->template = $template;
		$this->user = $user;
		$this->cache = $cache;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
		$this->request = $request;
		$this->pagination = $pagination;
		$this->content_visibility = $content_visibility;
		$this->dispatcher = $dispatcher;
		$this->groups_table = $groups_table;
	}

	public function main($action, $forum, $topic, $user)
	{
		$action = (string) $action;
		$forum = (int) $forum;
		$topic = (int) $topic;
		$user = (int) $user;

		// Grab data
		$q = utf8_strtoupper(utf8_normalize_nfc($this->request->variable('q', '', true)));

		$this->user->add_lang_ext('alg/liveSearch', 'live_search');

		if (!$this->is_allowed($action) || !$this->is_query_valid($action, $q))
		{
			$this->send_results(array());
			return;
		}

		switch ($action)
		{
			case 'forum':
				$this->live_search_forum($q);
			break;
			case 'topic':
			case 'similartopic':
				$this->live_search_topic($q);
			break;
			case 'user':
			case 'userpm':
				$this->live_search_user($action, $q);
			break;
			case 'usertopic':
				$this->live_search_usertopic($forum, $topic, $user);
			break;
			case 'userpost':
				$this->live_search_userpost($forum, $topic, $user);
			break;
			case 'group':
				$this->live_search_group($q);
			break;
			default:
				$this->send_results(array());
		}
	}

	/**
	* Check whether the current user may use the requested search endpoint.
	*
	* @param string $action
	* @return bool
	*/
	private function is_allowed($action)
	{
		if ((int) $this->user->data['user_id'] === ANONYMOUS && empty($this->config['live_search_show_for_guest']))
		{
			return false;
		}

		switch ($action)
		{
			case 'forum':
				return !empty($this->config['live_search_on_off_forum']);
			case 'topic':
			case 'similartopic':
				return !empty($this->config['live_search_on_off_topic']) && $this->auth->acl_get('u_search');
			case 'user':
			case 'usertopic':
			case 'userpost':
				return !empty($this->config['live_search_on_off_user']) && $this->auth->acl_get('u_search');
			case 'userpm':
				return !empty($this->config['live_search_on_off_user'])
					&& (int) $this->user->data['user_id'] !== ANONYMOUS
					&& $this->auth->acl_get('u_sendpm');
			case 'group':
				return !empty($this->config['live_search_on_off_acp']) && $this->auth->acl_get('a_');
		}

		return false;
	}

	/**
	* Validate the search query length against the configured minimum.
	*
	* @param string $action
	* @param string $q
	* @return bool
	*/
	private function is_query_valid($action, $q)
	{
		if (in_array($action, array('usertopic', 'userpost')))
		{
			return true;
		}

		return utf8_strlen($q) >= $this->get_min_chars($action);
	}

	/**
	* Get the configured minimum number of characters for the search type.
	*
	* @param string $action
	* @return int
	*/
	private function get_min_chars($action)
	{
		switch ($action)
		{
			case 'forum':
				$key = 'live_search_min_num_symblols_forum';
			break;
			case 'user':
			case 'userpm':
				$key = 'live_search_min_num_symblols_user';
			break;
			case 'group':
				$key = 'live_search_min_num_symblols_acp_group';
			break;
			case 'topic':
			case 'similartopic':
			default:
				$key = 'live_search_min_num_symblols_topic';
			break;
		}

		return max(1, isset($this->config[$key]) ? (int) $this->config[$key] : 1);
	}

	/**
	* Get the configured maximum number of results for the search type.
	*
	* @param string $action
	* @return int
	*/
	private function get_limit($action)
	{
		switch ($action)
		{
			case 'forum':
				$key = 'live_search_max_items_to_show_forum';
				$default = 20;
			break;
			case 'user':
			case 'userpm':
				$key = 'live_search_max_items_to_show_user';
				$default = 20;
			break;
			case 'group':
				$key = 'live_search_max_items_to_show_acp';
				$default = 20;
			break;
			case 'topic':
			case 'similartopic':
			default:
				$key = 'live_search_max_items_to_show_topic';
				$default = 20;
			break;
		}

		return max(1, isset($this->config[$key]) ? (int) $this->config[$key] : $default);
	}

	/**
	* Send the search results as a JSON array and exit.
	*
	* @param array $data
	* @return void
	*/
	private function send_results(array $data)
	{
		$json_response = new \phpbb\json_response();
		$json_response->send($data);
	}

	/**
	* Get the excluded forum ids from the configuration.
	*
	* @return array
	*/
	private function get_configured_excluded_forums()
	{
		if (empty($this->config['live_search_exclude_forums']))
		{
			return array();
		}

		$exclude_forums = array_filter(array_map('intval', explode(',', $this->config['live_search_exclude_forums'])));
		return array_values(array_unique($exclude_forums));
	}

	private function live_search_forum($q)
	{
		$allowed_forums = array_keys($this->auth->acl_getf('f_read', true));
		if (!sizeof($allowed_forums))
		{
			$this->send_results(array());
			return;
		}

		$sql = 'SELECT f.forum_id, f.forum_name, pf.forum_name as forum_parent_name
				FROM ' . FORUMS_TABLE . ' f
				LEFT JOIN ' . FORUMS_TABLE . ' pf ON f.parent_id = pf.forum_id
				WHERE UPPER(f.forum_name) ' . $this->db->sql_like_expression($this->db->get_any_char() . $q . $this->db->get_any_char()) . '
				AND ' . $this->db->sql_in_set('f.forum_id', $allowed_forums) . '
				ORDER BY CASE WHEN UPPER(f.forum_name) ' . $this->db->sql_like_expression($q . $this->db->get_any_char()) . ' THEN 0 ELSE 1 END, f.forum_name';
		$result = $this->db->sql_query_limit($sql, $this->get_limit('forum'));

		$rows = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$key = $row['forum_name'];
			if ($row['forum_parent_name'])
			{
				$key .= ' (' . $row['forum_parent_name'] . ')';
			}
			$rows[] = array($key, (string) $row['forum_id']);
		}
		$this->db->sql_freeresult($result);

		$this->send_results($rows);
	}

	private function live_search_topic($q)
	{
		$ex_fid_ary = array_map('intval', array_keys($this->auth->acl_getf('!f_read', true)));
		$ex_fid_ary = array_values(array_unique(array_merge($ex_fid_ary, $this->get_configured_excluded_forums())));

		$where = 't.topic_status <> ' . ITEM_MOVED
			. ' AND ' . $this->content_visibility->get_global_visibility_sql('topic', $ex_fid_ary, 't.')
			. ' AND UPPER(t.topic_title) ' . $this->db->sql_like_expression($this->db->get_any_char() . $q . $this->db->get_any_char());

		$sql_array = array(
			'SELECT'	=> 't.topic_id, t.topic_title, t.forum_id, f.forum_name',
			'FROM'		=> array(TOPICS_TABLE => 't'),
			'LEFT_JOIN'	=> array(
				array(
					'FROM'	=> array(FORUMS_TABLE => 'f'),
					'ON'	=> 'f.forum_id = t.forum_id',
				),
			),
			'WHERE'		=> $where,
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

		$sql = $this->db->sql_build_query('SELECT', $sql_array);
		$result = $this->db->sql_query_limit($sql, $this->get_limit('topic'));

		$rowset = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rowset[(int) $row['topic_id']] = $row;
		}
		$this->db->sql_freeresult($result);

		/**
		* Modify the rowset data
		*
		* @event alg.livesearch.topics_modify_rowset
		* @var	array	rowset		Array with topics results data
		* @since 2.0.4
		*/
		$vars = array(
			'rowset',
		);
		extract($this->dispatcher->trigger_event('alg.livesearch.topics_modify_rowset', compact($vars)));

		$rows = array();
		foreach ($rowset as $row)
		{
			$rows[] = array(
				censor_text($row['topic_title']),
				(string) $row['topic_id'],
				(string) $row['forum_id'],
				' (' . $row['forum_name'] . ')',
			);
		}

		$this->send_results($rows);
	}

	private function live_search_group($q)
	{
		$limit = $this->get_limit('group');
		$sql = 'SELECT group_id, group_name, group_type FROM ' . $this->groups_table . '
				ORDER BY group_type DESC, group_name ASC';
		$result = $this->db->sql_query($sql);

		$rows = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$key = $row['group_type'] == GROUP_SPECIAL && isset($this->user->lang['G_' . $row['group_name']])
				? $this->user->lang['G_' . $row['group_name']]
				: $row['group_name'];

			if (strpos(utf8_strtoupper($key), $q) === 0)
			{
				$rows[] = array($key, (string) $row['group_id']);
				if (sizeof($rows) >= $limit)
				{
					break;
				}
			}
		}
		$this->db->sql_freeresult($result);

		$this->send_results($rows);
	}

	private function live_search_user($action, $q)
	{
		$q_clean = utf8_clean_string($q);
		if ($q_clean === '')
		{
			$this->send_results(array());
			return;
		}

		$this->user->add_lang('memberlist');

		$sql = 'SELECT field_name, field_contact_desc, field_contact_url FROM ' . PROFILE_FIELDS_TABLE . '
				WHERE field_is_contact = 1 AND field_active = 1 AND field_no_view = 0
				ORDER BY field_order';
		$result = $this->db->sql_query($sql);

		$fields_list = '';
		$user_contacts = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$user_contacts[] = $row;
			$fields_list .= ', pf_' . $row['field_name'];
		}
		$this->db->sql_freeresult($result);

		$sql = 'SELECT u.user_id, u.username, u.user_allow_pm, u.user_allow_viewemail, u.user_type,
					u.user_inactive_reason, u.user_jabber, u.user_email' . $fields_list . '
				FROM ' . USERS_TABLE . ' u
				LEFT JOIN ' . PROFILE_FIELDS_DATA_TABLE . ' pf ON u.user_id = pf.user_id
				WHERE u.user_type IN (' . USER_NORMAL . ', ' . USER_FOUNDER . ')
					AND u.username_clean ' . $this->db->sql_like_expression($q_clean . $this->db->get_any_char()) . '
				ORDER BY u.username_clean';
		$result = $this->db->sql_query_limit($sql, $this->get_limit('user'));

		$rows = array();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$user_id = (int) $row['user_id'];
			$contacts = array();

			if ((int) $this->user->data['user_id'] !== ANONYMOUS)
			{
				$contacts[] = array(
					'profile',
					$this->user->lang['LIVE_SEARCH_GO_PROFILE'],
					append_sid("{$this->phpbb_root_path}memberlist.$this->php_ext", 'mode=viewprofile&amp;u=' . $user_id),
				);
			}

			$url = $this->get_url_pm($row);
			if ($url)
			{
				$contacts[] = array('pm', $this->user->lang['SEND_PRIVATE_MESSAGE'], $url);
			}

			$url = $this->get_url_email($row);
			if ($url)
			{
				$contacts[] = array('email', $this->user->lang['SEND_EMAIL'], $url);
			}

			$url = $this->get_url_jabber($row);
			if ($url)
			{
				$contacts[] = array('jabber', $this->user->lang['JABBER'], $url);
			}

			foreach ($user_contacts as $contact)
			{
				$field_name = 'pf_' . $contact['field_name'];
				if (!empty($row[$field_name]))
				{
					$contacts[] = $this->build_user_contact($contact, $row[$field_name]);
				}
			}

			$rows[] = array_merge(array($row['username'], (string) $user_id), $contacts);
		}
		$this->db->sql_freeresult($result);

		$this->send_results($rows);
	}

	private function live_search_usertopic($forum, $topic, $user)
	{
		include_once($this->phpbb_root_path . 'includes/functions_display.' . $this->php_ext);
		$this->user->add_lang(array('search'));

		$forum_id = (int) $forum;
		$topic_id = (int) $topic;
		$author_id = (int) $user;
		$user_id = (int) $this->user->data['user_id'];

		// Grab icons
		$icons = $this->cache->obtain_icons();

		$u_search = append_sid("{$this->phpbb_root_path}app.$this->php_ext/liveSearch/usertopic/$forum_id/$topic_id/$author_id");

		// Define initial vars
		$page_title = $this->user->lang['SEARCH'];
		$template_html = 'live_search_results.html';
		$start = max(0, (int) $this->request->variable('start', 0));
		$per_page = max(1, (int) $this->config['topics_per_page']);

		$ex_fid_ary = array_map('intval', array_keys($this->auth->acl_getf('!f_read', true)));
		$ex_fid_ary = array_values(array_unique(array_merge($ex_fid_ary, $this->get_configured_excluded_forums())));

		$subforum_sql = $this->build_subforums_search($forum_id);
		$visibility_sql = $this->content_visibility->get_global_visibility_sql('topic', $ex_fid_ary, 't.');

		$where = 't.topic_status <> ' . ITEM_MOVED . '
			AND ' . $visibility_sql . '
			AND t.topic_poster = ' . $author_id . $subforum_sql;
		if ($forum_id && $subforum_sql === '')
		{
			$where .= ' AND 1 = 0';
		}

		$sql = 'SELECT COUNT(t.topic_id) AS total_count
			FROM ' . TOPICS_TABLE . ' t
			WHERE ' . $where;
		$result = $this->db->sql_query($sql);
		$total_count = (int) $this->db->sql_fetchfield('total_count');
		$this->db->sql_freeresult($result);

		$username = $this->get_username($author_id);

		$forum_data = ($forum_id && $this->auth->acl_get('f_read', $forum_id)) ? $this->get_forum_data($forum_id) : array('forum_name' => '', 'has_subforums' => false);
		$forum_name = $forum_data['forum_name'];
		$forum_has_subforums = $forum_data['has_subforums'];

		if ($total_count)
		{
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
						'ON'	=> 'tt.user_id = ' . $user_id . ' AND t.topic_id = tt.topic_id',
					),
					array(
						'FROM'	=> array(FORUMS_TRACK_TABLE => 'ft'),
						'ON'	=> 'ft.user_id = ' . $user_id . ' AND ft.forum_id = f.forum_id',
					),
					array(
						'FROM'	=> array(USERS_TABLE => 'u'),
						'ON'	=> 't.topic_last_poster_id = u.user_id',
					),
				),
				'WHERE'		=> $where,
				'ORDER_BY'	=> 't.topic_last_post_time DESC',
			);

			$total_match_count = min($total_count, 1000);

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

			$result = $this->db->sql_query_limit($this->db->sql_build_query('SELECT', $sql_array), $per_page, $start);

			$rowset = array();
			while ($row = $this->db->sql_fetchrow($result))
			{
				$rowset[(int) $row['topic_id']] = $row;
			}
			$this->db->sql_freeresult($result);

			/**
			* Modify the rowset data
			*
			* @event alg.livesearch.usertopics_modify_rowset
			* @var	array	rowset					Array with topics results data
			* @var	int 	total_match_count					Array with topics results data
			* @since 2.0.4
			*/
			$vars = array(
				'rowset',
				'total_match_count',
			);
			extract($this->dispatcher->trigger_event('alg.livesearch.usertopics_modify_rowset', compact($vars)));

			foreach ($rowset as $row)
			{
				$ls_forum_id = (int) $row['forum_id'];
				$ls_topic_id = (int) $row['topic_id'];

				$topic_tracking_info = array();
				if ($this->user->data['is_registered'] && $this->config['load_db_lastread'] && empty($this->config['ls_topics_cache']))
				{
					$topic_tracking_info = get_topic_tracking($ls_forum_id, $ls_topic_id, $rowset, array($ls_forum_id => $row['f_mark_time']));
				}
				else if ($this->config['load_anon_lastread'] || $this->user->data['is_registered'])
				{
					$topic_tracking_info = get_complete_topic_tracking($ls_forum_id, $ls_topic_id);
				}

				$replies = $this->content_visibility->get_count('topic_posts', $row, $ls_forum_id) - 1;
				$folder_img = $folder_alt = $topic_type = '';
				$unread_topic = (isset($topic_tracking_info[$ls_topic_id]) && $row['topic_last_post_time'] > $topic_tracking_info[$ls_topic_id]) ? true : false;

				topic_status($row, $replies, $unread_topic, $folder_img, $folder_alt, $topic_type);
				$topic_unapproved = ($row['topic_visibility'] == ITEM_UNAPPROVED && $this->auth->acl_get('m_approve', $ls_forum_id)) ? true : false;
				$posts_unapproved = ($row['topic_visibility'] == ITEM_APPROVED && $row['topic_posts_unapproved'] && $this->auth->acl_get('m_approve', $ls_forum_id)) ? true : false;

				$result_forum_id = (int) $row['forum_id'];
				$result_topic_id = (int) $row['topic_id'];
				$live_search_topic_link_type = isset($this->config['live_search_topic_link_type']) ? (bool) $this->config['live_search_topic_link_type'] : true;

				$view_topic_url_params = $live_search_topic_link_type ? "f=$result_forum_id&amp;t=$result_topic_id" : "t=$result_topic_id";
				$view_topic_url = append_sid("{$this->phpbb_root_path}viewtopic.$this->php_ext", $view_topic_url_params);
				$topic_deleted = $row['topic_visibility'] == ITEM_DELETED;
				$u_mcp_queue = ($topic_unapproved || $posts_unapproved) ? append_sid("{$this->phpbb_root_path}mcp.$this->php_ext", 'i=queue&amp;mode=' . (($topic_unapproved) ? 'approve_details' : 'unapproved_posts') . "&amp;t=$result_topic_id", true, $this->user->session_id) : '';
				$u_mcp_queue = (!$u_mcp_queue && $topic_deleted) ? append_sid("{$this->phpbb_root_path}mcp.$this->php_ext", "i=queue&amp;mode=deleted_topics&amp;t=$result_topic_id", true, $this->user->session_id) : '';

				$tpl_ary = array(
					'TOPIC_TITLE'		=> censor_text($row['topic_title']),
					'FORUM_TITLE'		=> $row['forum_name'],
					'TOPIC_AUTHOR_FULL'			=> get_username_string('full', $row['topic_poster'], $row['topic_first_poster_name'], $row['topic_first_poster_colour']),
					'FIRST_POST_TIME'			=> $this->user->format_date($row['topic_time']),
					'TOPIC_REPLIES'		=> $replies,
					'TOPIC_VIEWS'		=> $row['topic_views'],
					'LAST_POST_AUTHOR_FULL'		=> get_username_string('full', $row['topic_last_poster_id'], $row['topic_last_poster_name'], $row['topic_last_poster_colour']),
					'LAST_POST_TIME'			=> $this->user->format_date($row['topic_last_post_time']),
					'ATTACH_ICON_IMG'		=> ($this->auth->acl_get('u_download') && $this->auth->acl_get('f_download', $ls_forum_id) && $row['topic_attachment']) ? $this->user->img('icon_topic_attach', $this->user->lang['TOTAL_ATTACHMENTS']) : '',
					'S_UNREAD_TOPIC'		=> $unread_topic,
					'S_TOPIC_UNAPPROVED'	=> $topic_unapproved,
					'S_POSTS_UNAPPROVED'	=> $posts_unapproved,
					'TOPIC_IMG_STYLE'		=> $folder_img,
					'TOPIC_FOLDER_IMG'		=> $this->user->img($folder_img, $folder_alt),
					'TOPIC_FOLDER_IMG_ALT'	=> $this->user->lang[$folder_alt],

					'TOPIC_ICON_IMG'		=> (!empty($icons[$row['icon_id']])) ? $icons[$row['icon_id']]['img'] : '',
					'TOPIC_ICON_IMG_WIDTH'	=> (!empty($icons[$row['icon_id']])) ? $icons[$row['icon_id']]['width'] : '',
					'TOPIC_ICON_IMG_HEIGHT'	=> (!empty($icons[$row['icon_id']])) ? $icons[$row['icon_id']]['height'] : '',
					'UNAPPROVED_IMG'		=> ($topic_unapproved || $posts_unapproved) ? $this->user->img('icon_topic_unapproved', ($topic_unapproved) ? 'TOPIC_UNAPPROVED' : 'POSTS_UNAPPROVED') : '',
					'S_TOPIC_DELETED'		=> $topic_deleted,
					'S_TOPIC_REPORTED'		=> (!empty($row['topic_reported']) && $this->auth->acl_get('m_report', $ls_forum_id)) ? true : false,
					'U_MCP_REPORT'			=> append_sid("{$this->phpbb_root_path}mcp.$this->php_ext", 'i=reports&amp;mode=reports&amp;t=' . $result_topic_id, true, $this->user->session_id),
					'S_HAS_POLL'			=> ($row['poll_start']) ? true : false,

					'NEWEST_POST_IMG'	=> $this->user->img('icon_topic_newest', 'VIEW_NEWEST_POST'),
					'U_NEWEST_POST'			=> append_sid("{$this->phpbb_root_path}viewtopic.$this->php_ext", $view_topic_url_params . '&amp;view=unread') . '#unread',
					'U_VIEW_TOPIC'		=> $view_topic_url,
					'U_VIEW_FORUM'		=> append_sid("{$this->phpbb_root_path}viewforum.$this->php_ext", 'f=' . $row['forum_id']),
					'U_MCP_QUEUE'			=> $u_mcp_queue,
					'U_LAST_POST'			=> append_sid("{$this->phpbb_root_path}viewtopic.$this->php_ext", $view_topic_url_params . '&amp;p=' . $row['topic_last_post_id']) . '#p' . $row['topic_last_post_id'],
				);
				/**
				* Modify the topic data before it is assigned to the template
				*
				* @event alg.livesearch.modify_tpl_ary_livesearch_usertopics
				* @var	array	row			Array with topic data
				* @var	array	tpl_ary		Template block array with topic data
				* @since 1.0.0
				*/
				$vars = array('row', 'tpl_ary');
				extract($this->dispatcher->trigger_event('alg.livesearch.modify_tpl_ary_livesearch_usertopics', compact($vars)));

				$this->template->assign_block_vars('livesearchresults', $tpl_ary);
				$this->pagination->generate_template_pagination($view_topic_url, 'livesearchresults.pagination', 'start', $replies + 1, $this->config['posts_per_page'], 1, true, true);
			}
			$this->pagination->generate_template_pagination($u_search, 'pagination', 'start', $total_count, $per_page, $start);
		}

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
			'SEARCH_MATCHES'	=>  $total_count == 0 ? '' : $this->user->lang('FOUND_SEARCH_MATCHES', $total_count),
			'SEARCH_MATCHES_TXT'	=>	$res_txt,
			'PAGE_NUMBER'		=> $total_count == 0 ? 0 : $this->pagination->on_page($total_count, $per_page, $start),
			'TOTAL_MATCHES'		=> $total_count,
			'REPORTED_IMG'		=> $this->user->img('icon_topic_reported', 'TOPIC_REPORTED'),
			'UNAPPROVED_IMG'	=> $this->user->img('icon_topic_unapproved', 'TOPIC_UNAPPROVED'),
			'DELETED_IMG'			 => $this->user->img('icon_topic_deleted', 'TOPIC_DELETED'),
			'POLL_IMG'				 => $this->user->img('icon_topic_poll', 'TOPIC_POLL'),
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
		$this->template->assign_vars($tpl_ary);

		page_header($page_title);

		$this->template->set_filenames(array(
			'body' => $template_html));

		make_jumpbox(append_sid("{$this->phpbb_root_path}viewforum.$this->php_ext"));
		page_footer();
	}


	private function live_search_userpost($forum, $topic, $user)
	{
		include_once($this->phpbb_root_path . 'includes/functions_display.' . $this->php_ext);

		$this->user->add_lang(array('search'));

		$forum_id = (int) $forum;
		$topic_id = (int) $topic;
		$author_id = (int) $user;

		$u_search = append_sid("{$this->phpbb_root_path}app.$this->php_ext/liveSearch/userpost/$forum_id/$topic_id/$author_id");

		$page_title = $this->user->lang['SEARCH'];
		$template_html = 'live_search_results.html';
		$start = max(0, (int) $this->request->variable('start', 0));
		$per_page = max(1, (int) $this->config['posts_per_page']);

		$ex_fid_ary = array_map('intval', array_keys($this->auth->acl_getf('!f_read', true)));
		$ex_fid_ary = array_values(array_unique(array_merge($ex_fid_ary, $this->get_configured_excluded_forums())));

		$subforum_sql = $this->build_subforums_search($forum_id);
		$post_visibility_sql = $this->content_visibility->get_global_visibility_sql('post', $ex_fid_ary, 'p.');
		$topic_visibility_sql = $this->content_visibility->get_global_visibility_sql('topic', $ex_fid_ary, 't.');

		$where = 't.topic_status <> ' . ITEM_MOVED . '
			AND ' . $topic_visibility_sql . '
			AND ' . $post_visibility_sql . '
			AND p.poster_id = ' . $author_id . $subforum_sql;
		if ($topic_id)
		{
			$where .= ' AND p.topic_id = ' . $topic_id;
		}
		if ($forum_id && $subforum_sql === '')
		{
			$where .= ' AND 1 = 0';
		}

		$sql = 'SELECT COUNT(p.post_id) AS total_count
			FROM ' . POSTS_TABLE . ' p
			LEFT JOIN ' . TOPICS_TABLE . ' t ON (p.topic_id = t.topic_id)
			WHERE ' . $where;
		$result = $this->db->sql_query($sql);
		$total_count = (int) $this->db->sql_fetchfield('total_count');
		$this->db->sql_freeresult($result);

		$username = $this->get_username($author_id);
		$forum_data = ($forum_id && $this->auth->acl_get('f_read', $forum_id)) ? $this->get_forum_data($forum_id) : array('forum_name' => '', 'has_subforums' => false);
		$forum_name = $forum_data['forum_name'];
		$forum_has_subforums = $forum_data['has_subforums'];
		$topic_name = ($topic_id && $total_count) ? $this->get_topic_title($topic_id) : '';
		if ($total_count)
		{
			$sql_array = array(
				'SELECT'	=> 'p.*, f.forum_id, f.forum_name, t.*, u.username, u.username_clean, u.user_sig, u.user_sig_bbcode_uid, u.user_colour ',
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
				'WHERE'		=> $where ,
				'ORDER_BY'	=> ' p.post_time DESC  ',
			);
			$total_match_count = min($total_count, 1000);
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

			$result = $this->db->sql_query_limit($this->db->sql_build_query('SELECT', $sql_array),  $per_page, $start);

				$row_count = 0;
			$rowset = array();
			while ($row = $this->db->sql_fetchrow($result))
			{
				$rowset[] = $row;
			}
		/**
		* Modify the rowset of posts data
		*
		* @event alg.livesearch.userposts_modify_rowset
		* @var	array	rowset					Array with the search results data
		* @var	int 	total_match_count		The total number of search matches
		* @since 2.0.3
		* @changed 2.0.4 Added total_match_count
		*/
			$vars = array(
			'rowset',
			'total_match_count',
		);
		extract($this->dispatcher->trigger_event('alg.livesearch.userposts_modify_rowset', compact($vars)));
			foreach ($rowset as $row)
			{
				$ls_forum_id = (int) $row['forum_id'];

				$replies = $this->content_visibility->get_count('topic_posts', $row, $ls_forum_id) - 1;

				$result_topic_id = (int) $row['topic_id'];
				$view_topic_url_params = 'f=' . $row['forum_id'] . '&amp;t=' . $result_topic_id;
				$view_topic_url = append_sid("{$this->phpbb_root_path}viewtopic.$this->php_ext", $view_topic_url_params);
				$parse_flags = ((int) $row['bbcode_bitfield'] ? OPTION_FLAG_BBCODE : 0) | OPTION_FLAG_SMILIES;
				$row['post_text'] = generate_text_for_display($row['post_text'], $row['bbcode_uid'], $row['bbcode_bitfield'], $parse_flags, false);

				$tpl_ary = array(
					'POST_AUTHOR_FULL'		=> get_username_string('full', $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']),
					'POST_AUTHOR_COLOUR'	=> get_username_string('colour', $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']),
					'POST_AUTHOR'			=> get_username_string('username', $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']),
					'U_POST_AUTHOR'			=> get_username_string('profile', $row['poster_id'], $row['username'], $row['user_colour'], $row['post_username']),
					'U_VIEW_POST'			=> (!empty($row['post_id'])) ? append_sid("{$this->phpbb_root_path}viewtopic.$this->php_ext", "f={$row['forum_id']}&amp;t=" . $row['topic_id'] . '&amp;p=' . $row['post_id']) . '#p' . $row['post_id'] : '',
					'POST_SUBJECT'			=> $row['post_subject'],
					'POST_DATE'				=> (!empty($row['post_time'])) ? $this->user->format_date($row['post_time']) : '',
					'MESSAGE'				=> $row['post_text'],
					'TOPIC_TITLE'			=> censor_text($row['topic_title']),
					'FORUM_TITLE'			=> $row['forum_name'],
					'FIRST_POST_TIME'		=> $this->user->format_date($row['topic_time']),
					'TOPIC_REPLIES'			=> $replies,
					'TOPIC_VIEWS'			=> $row['topic_views'],
					'LAST_POST_AUTHOR_FULL'	=> get_username_string('full', $row['topic_last_poster_id'], $row['topic_last_poster_name'], $row['topic_last_poster_colour']),
					'LAST_POST_TIME'		=> $this->user->format_date($row['topic_last_post_time']),
					'U_VIEW_TOPIC'			=> $view_topic_url,
					'U_VIEW_FORUM'			=> append_sid("{$this->phpbb_root_path}viewforum.$this->php_ext", 'f=' . $row['forum_id']),
					'S_POST_REPORTED'		=> !empty($row['post_reported']),
				);
				/**
				* Modify the topic data before it is assigned to the template
				*
				* @event alg.livesearch.modify_tpl_ary_livesearch_userposts
				* @var	array	row			Array with topic data
				* @var	array	tpl_ary		Template block array with topic data
				* @since 1.0.0
				*/
				$vars = array('row', 'tpl_ary');
				extract($this->dispatcher->trigger_event('alg.livesearch.modify_tpl_ary_livesearch_userposts', compact($vars)));

				$this->template->assign_block_vars('livesearchresults', $tpl_ary);
			}
			$this->pagination->generate_template_pagination($u_search, 'pagination', 'start', $total_count, $per_page, $start);
		}
		if ($topic_id)
		{
			$res_txt =  sprintf($this->user->lang['LIVESEARCH_USERPOST_RESULT_IN_TOPIC'], $username, $topic_name, $forum_name);
		}
		else
		{
			if ($forum_id)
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
		}
		$tpl_ary = array(
			'S_SHOW_TOPICS'		=> 0,
			'S_SEARCH_ACTION'	=> $u_search,
			'SEARCH_MATCHES'	=>  $total_count == 0 ? '' : $this->user->lang('FOUND_SEARCH_MATCHES', $total_count),
			'SEARCH_MATCHES_TXT'	=>	$res_txt,
			'PAGE_NUMBER'		=> $total_count == 0 ? 0 : $this->pagination->on_page($total_count, $per_page, $start),
			'TOTAL_MATCHES'		=> $total_count,
			'REPORTED_IMG'		=> $this->user->img('icon_topic_reported', 'TOPIC_REPORTED'),
			'UNAPPROVED_IMG'	=> $this->user->img('icon_topic_unapproved', 'TOPIC_UNAPPROVED'),
			'DELETED_IMG'			 => $this->user->img('icon_topic_deleted', 'TOPIC_DELETED'),
			'POLL_IMG'				 => $this->user->img('icon_topic_poll', 'TOPIC_POLL'),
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
		$this->template->assign_vars($tpl_ary);
		page_header($page_title);
		$this->template->set_filenames(array(
			'body' => $template_html));

		make_jumpbox(append_sid("{$this->phpbb_root_path}viewforum.$this->php_ext"));
		page_footer();
	}

	private function build_subforums_search($forum_id)
	{
		$forum_id = (int) $forum_id;
		if ($forum_id <= 0)
		{
			return '';
		}

		$sql = 'SELECT left_id, right_id FROM ' . FORUMS_TABLE . ' WHERE forum_id = ' . $forum_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$row)
		{
			return '';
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

		if (!sizeof($forum_ids))
		{
			return '';
		}

		return ' AND ' . $this->db->sql_in_set('t.forum_id', $forum_ids);
	}

	/**
	* Get a username by user id.
	*
	* @param int $user_id
	* @return string
	*/
	private function get_username($user_id)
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
	* Get forum name and whether it has subforums.
	*
	* @param int $forum_id
	* @return array
	*/
	private function get_forum_data($forum_id)
	{
		$data = array(
			'forum_name'		=> '',
			'has_subforums'		=> false,
		);

		$forum_id = (int) $forum_id;
		if ($forum_id <= 0)
		{
			return $data;
		}

		$sql = 'SELECT forum_name, left_id, right_id FROM ' . FORUMS_TABLE . ' WHERE forum_id = ' . $forum_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if ($row)
		{
			$data['forum_name'] = $row['forum_name'];
			$data['has_subforums'] = ($row['right_id'] - $row['left_id'] > 1);
		}

		return $data;
	}

	/**
	* Get a censored topic title.
	*
	* @param int $topic_id
	* @return string
	*/
	private function get_topic_title($topic_id)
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
	* Build a contact entry for a profile field.
	*
	* @param array $contact Profile field definition
	* @param string $value Profile field value
	* @return array
	*/
	private function build_user_contact($contact, $value)
	{
		$desc = isset($this->user->lang[$contact['field_contact_desc']]) ? $this->user->lang[$contact['field_contact_desc']] : $contact['field_contact_desc'];

		return array(
			$contact['field_name'],
			$desc,
			sprintf($contact['field_contact_url'], $value),
		);
	}

	private function get_url_pm($seeking_user)
	{
		if ($this->user->data['user_id'] == ANONYMOUS)
		{
			return '';
		}

		$ids = array((int) $seeking_user['user_id']);
		// Can this user receive a Private Message?
		$can_receive_pm = (
			// They must be a "normal" user
			$seeking_user['user_type'] != USER_IGNORE &&

			// They must not be deactivated by the administrator
			($seeking_user['user_type'] != USER_INACTIVE || $seeking_user['user_inactive_reason'] != INACTIVE_MANUAL) &&

			// They must be able to read PMs
			$this->auth->acl_get_list($ids, 'u_readpm') &&

			// They must not be permanently banned (don't need. we give only active users)
			//!in_array($seeking_user['user_id'], $permanently_banned_users = phpbb_get_banned_user_ids(array_keys($user_cache), false)) &&

			// They must allow users to contact via PM
			(($this->auth->acl_gets('a_', 'm_') || $this->auth->acl_getf_global('m_')) || $seeking_user['user_allow_pm'])
	);

	$u_pm = '';

	if ($this->config['allow_privmsg'] && $this->auth->acl_get('u_sendpm') && $can_receive_pm)
	{
		$u_pm = append_sid("{$this->phpbb_root_path}ucp.$this->php_ext", 'i=pm&amp;mode=compose&amp;u' . $seeking_user['user_id']);
	}
	return $u_pm;

	}

	private function get_url_email($seeking_user)
	{
		$seeking_user_id = $seeking_user['user_id'];
		$url = '';
		if ($this->user->data['user_id'] != ANONYMOUS
			&& ((!empty($seeking_user['user_allow_viewemail']) && $this->auth->acl_get('u_sendemail')) || $this->auth->acl_get('a_email')))
		{
			$url = ($this->config['board_email_form'] && $this->config['email_enable']) ? append_sid("{$this->phpbb_root_path}memberlist.$this->php_ext", "email&amp;u=$seeking_user_id"): (($this->config['board_hide_emails'] && !$this->auth->acl_get('a_email')) ? '' : 'mailto:' . $seeking_user['user_email']);
		}
		return $url;
	}

	private function get_url_jabber($seeking_user)
	{
		$seeking_user_id = $seeking_user['user_id'];
		$url = '';
		if ($this->user->data['user_id'] != ANONYMOUS && $seeking_user['user_jabber'] && $this->auth->acl_get('u_sendim'))
		{
			$url = append_sid("{$this->phpbb_root_path}memberlist.$this->php_ext", "mode=contact&amp;action=jabber&amp;u=$seeking_user_id");
		}
		return $url;
	}
}
