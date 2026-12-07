<?php
/**
 *
 * @package livesearch
 * @copyright (c) 2014 alg
 * @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
 *
 */

namespace alg\livesearch\presenter;

/**
 * Build template rows for user topics and posts pages.
 */
class user_content_presenter
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\cache\service */
	protected $cache;

	/** @var \phpbb\content_visibility */
	protected $content_visibility;

	/** @var \phpbb\event\dispatcher_interface */
	protected $dispatcher;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $php_ext;

	/** @var array|null */
	protected $icons = null;

	/**
	 * Constructor
	 *
	 * @param \phpbb\config\config					$config				Config object
	 * @param \phpbb\auth\auth						$auth				Auth object
	 * @param \phpbb\user							$user				User object
	 * @param \phpbb\cache\service					$cache				Cache object
	 * @param \phpbb\content_visibility				$content_visibility	Content visibility object
	 * @param \phpbb\event\dispatcher_interface		$dispatcher			Event dispatcher object
	 * @param string								$phpbb_root_path	phpBB root path
	 * @param string								$php_ext			PHP extension
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\auth\auth $auth, \phpbb\user $user, \phpbb\cache\service $cache, \phpbb\content_visibility $content_visibility, \phpbb\event\dispatcher_interface $dispatcher, $phpbb_root_path, $php_ext)
	{
		$this->config = $config;
		$this->auth = $auth;
		$this->user = $user;
		$this->cache = $cache;
		$this->content_visibility = $content_visibility;
		$this->dispatcher = $dispatcher;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
	}

	/**
	 * Build a topic row for the user topics page.
	 *
	 * @param array $row		Topic row
	 * @param array $rowset		All topic rows (for tracking)
	 * @return array
	 */
	public function topic_tpl_ary(array $row, array $rowset)
	{
		// topic_status() is part of the display functions, which app.php does
		// not load by default.
		if (!function_exists('topic_status'))
		{
			include($this->phpbb_root_path . 'includes/functions_display.' . $this->php_ext);
		}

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
		$icons = $this->get_icons();

		$tpl_ary = array(
			'TOPIC_TITLE'		=> censor_text($row['topic_title']),
			'FORUM_TITLE'		=> $row['forum_name'],
			'TOPIC_AUTHOR_FULL'	=> get_username_string('full', $row['topic_poster'], $row['topic_first_poster_name'], $row['topic_first_poster_colour']),
			'FIRST_POST_TIME'	=> $this->user->format_date($row['topic_time']),
			'TOPIC_REPLIES'		=> $replies,
			'TOPIC_VIEWS'		=> $row['topic_views'],
			'LAST_POST_AUTHOR_FULL'	=> get_username_string('full', $row['topic_last_poster_id'], $row['topic_last_poster_name'], $row['topic_last_poster_colour']),
			'LAST_POST_TIME'	=> $this->user->format_date($row['topic_last_post_time']),
			'ATTACH_ICON_IMG'	=> ($this->auth->acl_get('u_download') && $this->auth->acl_get('f_download', $ls_forum_id) && $row['topic_attachment']) ? $this->user->img('icon_topic_attach', $this->user->lang['TOTAL_ATTACHMENTS']) : '',
			'S_UNREAD_TOPIC'	=> $unread_topic,
			'S_TOPIC_UNAPPROVED'	=> $topic_unapproved,
			'S_POSTS_UNAPPROVED'	=> $posts_unapproved,
			'TOPIC_IMG_STYLE'	=> $folder_img,
			'TOPIC_FOLDER_IMG'	=> $this->user->img($folder_img, $folder_alt),
			'TOPIC_FOLDER_IMG_ALT'	=> $this->user->lang[$folder_alt],
			'TOPIC_ICON_IMG'	=> (!empty($icons[$row['icon_id']])) ? $icons[$row['icon_id']]['img'] : '',
			'TOPIC_ICON_IMG_WIDTH'	=> (!empty($icons[$row['icon_id']])) ? $icons[$row['icon_id']]['width'] : '',
			'TOPIC_ICON_IMG_HEIGHT'	=> (!empty($icons[$row['icon_id']])) ? $icons[$row['icon_id']]['height'] : '',
			'UNAPPROVED_IMG'	=> ($topic_unapproved || $posts_unapproved) ? $this->user->img('icon_topic_unapproved', ($topic_unapproved) ? 'TOPIC_UNAPPROVED' : 'POSTS_UNAPPROVED') : '',
			'S_TOPIC_DELETED'	=> $topic_deleted,
			'S_TOPIC_REPORTED'	=> (!empty($row['topic_reported']) && $this->auth->acl_get('m_report', $ls_forum_id)) ? true : false,
			'U_MCP_REPORT'		=> append_sid("{$this->phpbb_root_path}mcp.$this->php_ext", 'i=reports&amp;mode=reports&amp;t=' . $result_topic_id, true, $this->user->session_id),
			'S_HAS_POLL'		=> ($row['poll_start']) ? true : false,
			'NEWEST_POST_IMG'	=> $this->user->img('icon_topic_newest', 'VIEW_NEWEST_POST'),
			'U_NEWEST_POST'		=> append_sid("{$this->phpbb_root_path}viewtopic.$this->php_ext", $view_topic_url_params . '&amp;view=unread') . '#unread',
			'U_VIEW_TOPIC'		=> $view_topic_url,
			'U_VIEW_FORUM'		=> append_sid("{$this->phpbb_root_path}viewforum.$this->php_ext", 'f=' . $row['forum_id']),
			'U_MCP_QUEUE'		=> $u_mcp_queue,
			'U_LAST_POST'		=> append_sid("{$this->phpbb_root_path}viewtopic.$this->php_ext", $view_topic_url_params . '&amp;p=' . $row['topic_last_post_id']) . '#p' . $row['topic_last_post_id'],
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

		return array(
			'tpl_ary'			=> $tpl_ary,
			'pagination_url'	=> $view_topic_url,
			'replies'			=> $replies,
		);
	}

	/**
	 * Build a post row for the user posts page.
	 *
	 * @param array $row	Post row
	 * @return array
	 */
	public function post_tpl_ary(array $row)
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

		return $tpl_ary;
	}

	/**
	 * Get topic icons.
	 *
	 * @return array
	 */
	protected function get_icons()
	{
		if ($this->icons === null)
		{
			$this->icons = $this->cache->obtain_icons();
		}

		return $this->icons;
	}
}
