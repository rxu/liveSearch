<?php
/**
*
* @author Alg
* @version 1.0.0.0
* @license http://opensource.org/licenses/gpl-license.php GNU Public License
*
*/

namespace alg\livesearch\acp;

/**
* @package acp
*/
class acp_live_search_module
{
	var $u_action;
	var $new_config = array();

	/** @var bool */
	var $is_founder = false;

	/** @var array Forum list available to the current admin */
	var $forum_list = array();

	/** @var array All forum ids */
	var $all_forum_ids = array();

	/** @var array Forum ids readable by the current admin */
	var $readable_forum_ids = array();

	function main($id, $mode)
	{
		global $db, $user, $auth, $template, $request;
		global $config, $phpbb_root_path, $phpbb_admin_path, $phpEx, $phpbb_log;

		$this->tpl_name = 'acp_live_search';
		$this->page_title = 'ACP_LIVE_SEARCH_SETTINGS';
		$submit = $request->is_set_post('submit');

		$this->is_founder = isset($user->data['user_type']) && (int) $user->data['user_type'] === USER_FOUNDER;
		$this->readable_forum_ids = array_map('intval', array_keys($auth->acl_getf('f_read', true)));
		$this->forum_list = make_forum_select(false, false, true, false, false, false, true);
		$this->all_forum_ids = array_map('intval', array_keys($this->forum_list));

		if (!$this->is_founder)
		{
			$this->forum_list = array_intersect_key($this->forum_list, array_flip($this->readable_forum_ids));
		}

		$form_key = 'acp_live_search';
		add_form_key($form_key);
		$error = array();

		// We validate the complete config if whished

		if ($submit && !check_form_key($form_key))
		{
			$error[] = $user->lang['FORM_INVALID'];
		}
		// Do not write values if there is an error
		if (sizeof($error))
		{
			$submit = false;
		}

		if ($submit)
		{
			$live_search_on_off_forum = $request->variable('live_search_on_off_forum', false);
			$live_search_on_off_topic = $request->variable('live_search_on_off_topic', false);
			$live_search_on_off_user = $request->variable('live_search_on_off_user', false);
			$live_search_on_off_similartopic = $request->variable('live_search_on_off_similartopic', false);
			$live_search_on_off_acp = $request->variable('live_search_on_off_acp', false);
			$live_search_on_off_mcp = $request->variable('live_search_on_off_mcp', false);
			$live_search_show_in_new_window = $request->variable('live_search_show_in_new_window', 0);
			$live_search_show_for_guest = $request->variable('live_search_show_for_guest', 1);
			$live_search_hide_after_select = $request->variable('live_search_hide_after_select', 1);
			$live_search_topic_link_type = $request->variable('live_search_topic_link_type', 1);
			$live_search_use_eye_button = $request->variable('live_search_use_eye_button', 1);
			$live_search_exclude_forums = $this->normalise_exclude_forums(
				$request->variable('live_search_exclude_forums', array(0)),
				(string) $config['live_search_exclude_forums']
			);

			$config->set('live_search_on_off_forum', $live_search_on_off_forum);
			$config->set('live_search_on_off_topic', $live_search_on_off_topic);
			$config->set('live_search_on_off_user', $live_search_on_off_user);
			$config->set('live_search_on_off_similartopic', $live_search_on_off_similartopic);
			$config->set('live_search_on_off_acp', $live_search_on_off_acp);
			$config->set('live_search_on_off_mcp', $live_search_on_off_mcp);
			$config->set('live_search_show_in_new_window', $live_search_show_in_new_window);
			$config->set('live_search_show_for_guest', $live_search_show_for_guest);
			$config->set('live_search_hide_after_select', $live_search_hide_after_select);
			$config->set('live_search_topic_link_type', $live_search_topic_link_type);
			$config->set('live_search_use_eye_button', $live_search_use_eye_button);
			$config->set('live_search_exclude_forums', $live_search_exclude_forums);

			$phpbb_log->add('admin', $user->data['user_id'], $user->ip, 'LOG_CONFIG_' . strtoupper($mode));

			if ($live_search_on_off_forum)
			{
				$live_search_min_num_symblols_forum = max(1, (int) $request->variable('live_search_min_num_symblols_forum', 5));
				$live_search_max_items_to_show_forum = max(1, (int) $request->variable('live_search_max_items_to_show_forum', 20));
				$config->set('live_search_min_num_symblols_forum', $live_search_min_num_symblols_forum);
				$config->set('live_search_max_items_to_show_forum', $live_search_max_items_to_show_forum);
			}
			if ($live_search_on_off_topic)
			{
				$live_search_min_num_symblols_topic = max(1, (int) $request->variable('live_search_min_num_symblols_topic', 5));
				$live_search_max_items_to_show_topic = max(1, (int) $request->variable('live_search_max_items_to_show_topic', 20));
				$config->set('live_search_min_num_symblols_topic', $live_search_min_num_symblols_topic);
				$config->set('live_search_max_items_to_show_topic', $live_search_max_items_to_show_topic);
			}
			if ($live_search_on_off_user)
			{
				$live_search_min_num_symblols_user = max(1, (int) $request->variable('live_search_min_num_symblols_user', 5));
				$live_search_max_items_to_show_user = max(1, (int) $request->variable('live_search_max_items_to_show_user', 20));
				$config->set('live_search_min_num_symblols_user', $live_search_min_num_symblols_user);
				$config->set('live_search_max_items_to_show_user', $live_search_max_items_to_show_user);
			}

			if ($live_search_on_off_similartopic)
			{
				$live_search_min_num_symblols_similartopic = max(1, (int) $request->variable('live_search_min_num_symblols_similartopic', 5));
				$live_search_max_items_to_show_similartopic = max(1, (int) $request->variable('live_search_max_items_to_show_similartopic', 20));
				$config->set('live_search_min_num_symblols_similartopic', $live_search_min_num_symblols_similartopic);
				$config->set('live_search_max_items_to_show_similartopic', $live_search_max_items_to_show_similartopic);
			}
			if ($live_search_on_off_acp)
			{
				$live_search_min_num_symblols_acp_user = max(1, (int) $request->variable('live_search_min_num_symblols_acp_user', 1));
				$live_search_min_num_symblols_acp_forum = max(1, (int) $request->variable('live_search_min_num_symblols_acp_forum', 1));
				$live_search_min_num_symblols_acp_group = max(1, (int) $request->variable('live_search_min_num_symblols_acp_group', 1));
				$live_search_max_items_to_show_acp = max(1, (int) $request->variable('live_search_max_items_to_show_acp', 20));
				$config->set('live_search_min_num_symblols_acp_user', $live_search_min_num_symblols_acp_user);
				$config->set('live_search_min_num_symblols_acp_forum', $live_search_min_num_symblols_acp_forum);
				$config->set('live_search_min_num_symblols_acp_group', $live_search_min_num_symblols_acp_group);
				$config->set('live_search_max_items_to_show_acp', $live_search_max_items_to_show_acp);
			}
			if ($live_search_on_off_mcp)
			{
				$live_search_min_num_symblols_mcp_user = max(1, (int) $request->variable('live_search_min_num_symblols_mcp_user', 1));
				$live_search_min_num_symblols_mcp_forum = max(1, (int) $request->variable('live_search_min_num_symblols_mcp_forum', 1));
				$live_search_min_num_symblols_mcp_group = max(1, (int) $request->variable('live_search_min_num_symblols_mcp_group', 1));
				$live_search_max_items_to_show_mcp = max(1, (int) $request->variable('live_search_max_items_to_show_mcp', 20));
				$config->set('live_search_min_num_symblols_mcp_user', $live_search_min_num_symblols_mcp_user);
				$config->set('live_search_min_num_symblols_mcp_forum', $live_search_min_num_symblols_mcp_forum);
				$config->set('live_search_min_num_symblols_mcp_group', $live_search_min_num_symblols_mcp_group);
				$config->set('live_search_max_items_to_show_mcp', $live_search_max_items_to_show_mcp);
			}

			trigger_error($user->lang['CONFIG_UPDATED'] . adm_back_link($this->u_action));
		}

		$exclude_forums = array_filter(array_map('intval', explode(',', (string) $config['live_search_exclude_forums'])));
		$s_exclude_forum_options = '';
		foreach ($this->forum_list as $forum_id => $forum_row)
		{
			$selected = in_array((int) $forum_id, $exclude_forums, true);
			$s_exclude_forum_options .= '<option value="' . (int) $forum_id . '"'
				. ($selected ? ' selected="selected"' : '')
				. (!empty($forum_row['disabled']) ? ' disabled="disabled" class="disabled-option"' : '')
				. '>' . $forum_row['padding'] . $forum_row['forum_name'] . '</option>';
		}

		$template->assign_vars(array(
			'CHECKED_FORUM'	=>			isset($config['live_search_on_off_forum']) && $config['live_search_on_off_forum'] ? 'checked' : '',
			'CHECKED_TOPIC'	=>			isset($config['live_search_on_off_topic']) && $config['live_search_on_off_topic'] ? 'checked' : '',
			'CHECKED_USER'			=>  isset($config['live_search_on_off_user']) && $config['live_search_on_off_user'] ? 'checked' : '',
			'CHECKED_SIMILARTOPIC'	=>  isset($config['live_search_on_off_similartopic']) && $config['live_search_on_off_similartopic'] ? 'checked' : '',
			'CHECKED_ACP'			=>  isset($config['live_search_on_off_acp']) && $config['live_search_on_off_acp'] ? 'checked' : '',
			'CHECKED_MCP'			=>  isset($config['live_search_on_off_mcp']) && $config['live_search_on_off_mcp'] ? 'checked' : '',

			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_FORUM'	=>  isset($config['live_search_min_num_symblols_forum']) ? $config['live_search_min_num_symblols_forum'] : 0,
			'LIVE_SEARCH_MAX_ITEMS_TO_SHOW_FORUM'	=>  isset($config['live_search_max_items_to_show_forum']) ? $config['live_search_max_items_to_show_forum'] : 0,

			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_TOPIC'	=>  isset($config['live_search_min_num_symblols_topic']) ? $config['live_search_min_num_symblols_topic'] : 0,
			'LIVE_SEARCH_MAX_ITEMS_TO_SHOW_TOPIC'	=>  isset($config['live_search_max_items_to_show_topic']) ? $config['live_search_max_items_to_show_topic'] : 0,

			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_USER'	=>  isset($config['live_search_min_num_symblols_user']) ? $config['live_search_min_num_symblols_user'] : 0,
			'LIVE_SEARCH_MAX_ITEMS_TO_SHOW_USER'	=>  isset($config['live_search_max_items_to_show_user']) ? $config['live_search_max_items_to_show_user'] : 0,

			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_SIMILARTOPIC'	=>  isset($config['live_search_min_num_symblols_similartopic']) ? $config['live_search_min_num_symblols_similartopic'] : 0,
			'LIVE_SEARCH_MAX_ITEMS_TO_SHOW_SIMILARTOPIC'	=>  isset($config['live_search_max_items_to_show_similartopic']) ? $config['live_search_max_items_to_show_similartopic'] : 0,

			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_USER_ACP'		 =>  isset($config['live_search_min_num_symblols_acp_user'])	  ? $config['live_search_min_num_symblols_acp_user'] : 0,
			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_FORUM_ACP'	=>  isset($config['live_search_min_num_symblols_acp_forum']) ? $config['live_search_min_num_symblols_acp_forum'] : 0,
			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_GROUP_ACP'	=>  isset($config['live_search_min_num_symblols_acp_group']) ? $config['live_search_min_num_symblols_acp_group'] : 0,
			'LIVE_SEARCH_MAX_ITEMS_TO_SHOW_ACP'					=>  isset($config['live_search_max_items_to_show_acp'])			? $config['live_search_max_items_to_show_acp'] : 0,

			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_USER_MCP'		 =>  isset($config['live_search_min_num_symblols_mcp_user'])	  ? $config['live_search_min_num_symblols_mcp_user'] : 0,
			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_FORUM_MCP'	=>  isset($config['live_search_min_num_symblols_mcp_forum']) ? $config['live_search_min_num_symblols_mcp_forum'] : 0,
			'LIVE_SEARCH_MIN_NUM_SYMBLOLS_GROUP_MCP'	=>  isset($config['live_search_min_num_symblols_mcp_group']) ? $config['live_search_min_num_symblols_mcp_group'] : 0,
			'LIVE_SEARCH_MAX_ITEMS_TO_SHOW_MCP'					=>  isset($config['live_search_max_items_to_show_mcp'])			? $config['live_search_max_items_to_show_mcp'] : 0,

			'LIVE_SEARCH_SHOW_IN_NEW_WINDOW'	=>  isset($config['live_search_show_in_new_window']) ? $config['live_search_show_in_new_window'] : 0,
			'LIVE_SEARCH_SHOW_FOR_GUEST'	=>  isset($config['live_search_show_for_guest']) ? $config['live_search_show_for_guest'] : 1,
			'LIVE_SEARCH_HIDE_AFTER_SELECT'	=>  isset($config['live_search_hide_after_select']) ? $config['live_search_hide_after_select'] : 1,
			'LIVE_SEARCH_TOPIC_LINK_TYPE'	=>  isset($config['live_search_topic_link_type']) ? $config['live_search_topic_link_type'] : 1,
			'LIVE_SEARCH_USE_EYE_BUTTON'	=>  isset($config['live_search_use_eye_button']) ? $config['live_search_use_eye_button'] : 1,
			'S_EXCLUDE_FORUM_OPTIONS'	=> $s_exclude_forum_options,

			'S_ERROR'			=> (sizeof($error)) ? true : false,
			'ERROR_MSG'			=> implode('<br />', $error),
			'U_ACTION'			=> $this->u_action,
				)
		);

	}

	/**
	 * Normalise the posted excluded forum list.
	 *
	 * Preserve exclusions for forums the current admin cannot read when
	 * the admin is not a founder.
	 *
	 * @param array|int $posted
	 * @param string $current
	 * @return string
	 */
	protected function normalise_exclude_forums($posted, $current)
	{
		$ids = array();
		$posted = is_array($posted) ? $posted : array($posted);

		foreach ($posted as $forum_id)
		{
			$forum_id = (int) $forum_id;
			if ($forum_id > 0 && isset($this->forum_list[$forum_id]))
			{
				$ids[$forum_id] = $forum_id;
			}
		}

		if (!$this->is_founder)
		{
			foreach (array_filter(array_map('intval', explode(',', (string) $current))) as $forum_id)
			{
				if ($forum_id > 0
					&& in_array($forum_id, $this->all_forum_ids, true)
					&& !in_array($forum_id, $this->readable_forum_ids, true))
				{
					$ids[$forum_id] = $forum_id;
				}
			}
		}

		$ids = array_values($ids);
		sort($ids);

		return implode(',', $ids);
	}
}
