<?php
/**
 *
 * @package livesearch
 * @copyright (c) 2014 alg
 * @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
 *
 */

namespace alg\livesearch\controller;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Live search controller.
 */
class livesearch_ajax_handler
{
	/** @var \alg\livesearch\service\search_policy */
	protected $policy;

	/** @var \alg\livesearch\service\search_service */
	protected $search_service;

	/** @var \alg\livesearch\service\user_content_service */
	protected $user_content_service;

	/** @var \phpbb\template\template */
	protected $template;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\request\request_interface */
	protected $request;

	/** @var \phpbb\pagination */
	protected $pagination;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor
	 *
	 * @param \alg\livesearch\service\search_policy			$policy
	 * @param \alg\livesearch\service\search_service			$search_service
	 * @param \alg\livesearch\service\user_content_service	$user_content_service
	 * @param \phpbb\template\template						$template
	 * @param \phpbb\user									$user
	 * @param \phpbb\request\request_interface				$request
	 * @param \phpbb\pagination								$pagination
	 * @param string										$phpbb_root_path
	 * @param string										$php_ext
	 */
	public function __construct(\alg\livesearch\service\search_policy $policy, \alg\livesearch\service\search_service $search_service, \alg\livesearch\service\user_content_service $user_content_service, \phpbb\template\template $template, \phpbb\user $user, \phpbb\request\request_interface $request, \phpbb\pagination $pagination, $phpbb_root_path, $php_ext)
	{
		$this->policy = $policy;
		$this->search_service = $search_service;
		$this->user_content_service = $user_content_service;
		$this->template = $template;
		$this->user = $user;
		$this->request = $request;
		$this->pagination = $pagination;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
	}

	/**
	 * Handle the search request.
	 *
	 * @param string $action
	 * @param int $forum
	 * @param int $topic
	 * @param int $user
	 * @return JsonResponse
	 */
	public function main($action, $forum, $topic, $user)
	{
		$action = (string) $action;
		$forum = (int) $forum;
		$topic = (int) $topic;
		$user = (int) $user;

		$q = utf8_strtoupper(utf8_normalize_nfc($this->request->variable('q', '', true)));

		$this->user->add_lang_ext('alg/livesearch', 'live_search');

		if (!$this->policy->is_allowed($action) || !$this->policy->is_query_valid($action, $q))
		{
			return new JsonResponse(array());
		}

		switch ($action)
		{
			case 'forum':
				return new JsonResponse($this->search_service->search_forums($q, $this->get_forum_ids()));
			case 'topic':
			case 'similartopic':
				return new JsonResponse($this->search_service->search_topics($q));
			case 'user':
			case 'userpm':
				return new JsonResponse($this->search_service->search_users($q, $action));
			case 'group':
				return new JsonResponse($this->search_service->search_groups($q));
			case 'usertopic':
				$this->render_user_content($this->user_content_service->get_user_topics($forum, $topic, $user, $this->get_start()));
			break;
			case 'userpost':
				$this->render_user_content($this->user_content_service->get_user_posts($forum, $topic, $user, $this->get_start()));
			break;
		}

		return new JsonResponse(array());
	}

	/**
	 * Get the requested start offset.
	 *
	 * @return int
	 */
	protected function get_start()
	{
		return max(0, (int) $this->request->variable('start', 0));
	}

	/**
	 * Get the forum ids the forum search is limited to.
	 *
	 * The MCP move dialog sends the ids of its selectable destinations.
	 *
	 * @return array|null	Null when the results are not limited
	 */
	protected function get_forum_ids()
	{
		if (!$this->request->is_set('forum_ids'))
		{
			return null;
		}

		$forum_ids = array_map('intval', explode(',', (string) $this->request->variable('forum_ids', '')));

		return array_values(array_filter($forum_ids));
	}

	/**
	 * Render a user topics/posts page.
	 *
	 * @param array $data
	 * @return void
	 */
	protected function render_user_content(array $data)
	{
		foreach ($data['rows'] as $row)
		{
			$this->template->assign_block_vars('livesearchresults', $row['tpl_ary']);

			if (!empty($row['pagination_url']))
			{
				$this->pagination->generate_template_pagination($row['pagination_url'], 'livesearchresults.pagination', 'start', $row['replies'] + 1, $data['pagination_per_page'], 1, true, true);
			}
		}

		$this->pagination->generate_template_pagination($data['u_search'], 'pagination', 'start', $data['total_count'], $data['per_page'], $data['start']);

		$this->template->assign_vars($data['tpl_ary']);
		$this->template->set_filenames(array(
			'body' => 'live_search_results.html',
		));

		page_header($this->user->lang['SEARCH']);
		make_jumpbox(append_sid("{$this->phpbb_root_path}viewforum.$this->php_ext"));
		page_footer();
	}
}
