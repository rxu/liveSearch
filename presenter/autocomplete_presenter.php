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
 * Format autocomplete result rows for the JSON response.
 */
class autocomplete_presenter
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \phpbb\user */
	protected $user;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor
	 *
	 * @param \phpbb\config\config	$config				Config object
	 * @param \phpbb\auth\auth		$auth				Auth object
	 * @param \phpbb\user			$user				User object
	 * @param string				$phpbb_root_path	phpBB root path
	 * @param string				$php_ext			PHP extension
	 */
	public function __construct(\phpbb\config\config $config, \phpbb\auth\auth $auth, \phpbb\user $user, $phpbb_root_path, $php_ext)
	{
		$this->config = $config;
		$this->auth = $auth;
		$this->user = $user;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
	}

	/**
	 * Build a forum result row.
	 *
	 * @param array $row
	 * @return array
	 */
	public function forum_row(array $row)
	{
		$name = $row['forum_name'];
		if (!empty($row['forum_parent_name']))
		{
			$name .= ' (' . $row['forum_parent_name'] . ')';
		}

		return array($name, (string) $row['forum_id']);
	}

	/**
	 * Build a topic result row.
	 *
	 * @param array $row
	 * @return array
	 */
	public function topic_row(array $row)
	{
		return array(
			censor_text($row['topic_title']),
			(string) $row['topic_id'],
			(string) $row['forum_id'],
			' (' . $row['forum_name'] . ')',
		);
	}

	/**
	 * Build a group result row.
	 *
	 * @param array $row
	 * @return array
	 */
	public function group_row(array $row)
	{
		$name = $row['group_type'] == GROUP_SPECIAL && isset($this->user->lang['G_' . $row['group_name']])
			? $this->user->lang['G_' . $row['group_name']]
			: $row['group_name'];

		return array($name, (string) $row['group_id']);
	}

	/**
	 * Build a user result row with contact links.
	 *
	 * @param array $row				User row
	 * @param array $contact_fields		Profile contact fields
	 * @param string $mode				Search mode (user or userpm)
	 * @return array
	 */
	public function user_row(array $row, array $contact_fields, $mode)
	{
		$user_id = (int) $row['user_id'];
		$contacts = array();

		if ((int) $this->user->data['user_id'] !== ANONYMOUS)
		{
			$contacts[] = array(
				'profile',
				$this->user->lang['LIVE_SEARCH_GO_PROFILE'],
				append_sid("{$this->phpbb_root_path}memberlist.$this->php_ext", 'mode=viewprofile&u=' . $user_id, false),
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

		foreach ($contact_fields as $contact)
		{
			$field_name = 'pf_' . $contact['field_name'];
			if (!empty($row[$field_name]))
			{
				$contacts[] = $this->build_contact($contact, $row[$field_name]);
			}
		}

		return array_merge(array($row['username'], (string) $user_id), $contacts);
	}

	/**
	 * Build a contact entry for a profile field.
	 *
	 * @param array $contact
	 * @param string $value
	 * @return array
	 */
	protected function build_contact(array $contact, $value)
	{
		$desc = isset($this->user->lang[$contact['field_contact_desc']])
			? $this->user->lang[$contact['field_contact_desc']]
			: $contact['field_contact_desc'];

		return array(
			$contact['field_name'],
			$desc,
			sprintf($contact['field_contact_url'], $value),
		);
	}

	/**
	 * Get the private message URL for a user.
	 *
	 * @param array $seeking_user
	 * @return string
	 */
	protected function get_url_pm(array $seeking_user)
	{
		if ((int) $this->user->data['user_id'] === ANONYMOUS)
		{
			return '';
		}

		$ids = array((int) $seeking_user['user_id']);
		$can_receive_pm = (
			$seeking_user['user_type'] != USER_IGNORE
			&& ($seeking_user['user_type'] != USER_INACTIVE || $seeking_user['user_inactive_reason'] != INACTIVE_MANUAL)
			&& $this->auth->acl_get_list($ids, 'u_readpm')
			&& (($this->auth->acl_gets('a_', 'm_') || $this->auth->acl_getf_global('m_')) || $seeking_user['user_allow_pm'])
		);

		if ($this->config['allow_privmsg'] && $this->auth->acl_get('u_sendpm') && $can_receive_pm)
		{
			return append_sid("{$this->phpbb_root_path}ucp.$this->php_ext", 'i=pm&mode=compose&u' . (int) $seeking_user['user_id'], false);
		}

		return '';
	}

	/**
	 * Get the email URL for a user.
	 *
	 * @param array $seeking_user
	 * @return string
	 */
	protected function get_url_email(array $seeking_user)
	{
		$seeking_user_id = (int) $seeking_user['user_id'];

		if ((int) $this->user->data['user_id'] !== ANONYMOUS
			&& ((!empty($seeking_user['user_allow_viewemail']) && $this->auth->acl_get('u_sendemail')) || $this->auth->acl_get('a_email')))
		{
			return ($this->config['board_email_form'] && $this->config['email_enable'])
				? append_sid("{$this->phpbb_root_path}memberlist.$this->php_ext", "mode=email&u=$seeking_user_id", false)
				: (($this->config['board_hide_emails'] && !$this->auth->acl_get('a_email')) ? '' : 'mailto:' . $seeking_user['user_email']);
		}

		return '';
	}

	/**
	 * Get the Jabber URL for a user.
	 *
	 * @param array $seeking_user
	 * @return string
	 */
	protected function get_url_jabber(array $seeking_user)
	{
		$seeking_user_id = (int) $seeking_user['user_id'];

		if ((int) $this->user->data['user_id'] !== ANONYMOUS && !empty($seeking_user['user_jabber']) && $this->auth->acl_get('u_sendim'))
		{
			return append_sid("{$this->phpbb_root_path}memberlist.$this->php_ext", "mode=contact&action=jabber&u=$seeking_user_id", false);
		}

		return '';
	}
}
