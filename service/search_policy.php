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
 * Search policy: configuration switches, permissions and limits.
 */
class search_policy
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \phpbb\user */
	protected $user;

	/**
	 * Constructor
	 *
	 * @param \phpbb\config\config	$config	Config object
	 * @param \phpbb\auth\auth		$auth	Auth object
	 * @param \phpbb\user			$user	User object
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\auth\auth $auth, \phpbb\user $user)
	{
		$this->config = $config;
		$this->auth = $auth;
		$this->user = $user;
	}

	/**
	 * Check whether the current user may use the requested search endpoint.
	 *
	 * @param string $action
	 * @return bool
	 */
	public function is_allowed($action)
	{
		if ($this->is_guest() && empty($this->config['live_search_show_for_guest']))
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
					&& !$this->is_guest()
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
	public function is_query_valid($action, $q)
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
	public function get_min_chars($action)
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
	public function get_limit($action)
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
	 * Get forum ids the user may read.
	 *
	 * @return array
	 */
	public function get_readable_forum_ids()
	{
		return array_map('intval', array_keys($this->auth->acl_getf('f_read', true)));
	}

	/**
	 * Check whether the user may read the forum.
	 *
	 * @param int $forum_id
	 * @return bool
	 */
	public function can_read_forum($forum_id)
	{
		return $this->auth->acl_get('f_read', (int) $forum_id);
	}

	/**
	 * Get forum ids excluded from searches (unreadable and configured ones).
	 *
	 * @return array
	 */
	public function get_excluded_forum_ids()
	{
		$excluded = array_map('intval', array_keys($this->auth->acl_getf('!f_read', true)));

		if (!empty($this->config['live_search_exclude_forums']))
		{
			$configured = array_filter(array_map('intval', explode(',', $this->config['live_search_exclude_forums'])));
			$excluded = array_merge($excluded, $configured);
		}

		return array_values(array_unique($excluded));
	}

	/**
	 * Is the current user a guest?
	 *
	 * @return bool
	 */
	public function is_guest()
	{
		return (int) $this->user->data['user_id'] === ANONYMOUS;
	}
}
