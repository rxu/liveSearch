<?php
/**
 *
 * Live Search extension. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, alg
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace alg\livesearch\tests\functional;

/**
 * @group functional
 */
class live_search_test extends \phpbb_functional_test_case
{
	static protected function setup_extensions()
	{
		return array('alg/livesearch');
	}

	public function test_search_endpoints()
	{
		$this->login();

		// Create a topic with a percent-encoded XSS payload in the title.
		$payload = '%3Cimg src=x onerror=alert(1)%3E';
		$topic = $this->create_topic(2, $payload, 'Live search XSS payload test.');
		$this->assertNotEmpty($topic['topic_id']);

		// The eye toggle is rendered and the old plugin is gone.
		$crawler = self::request('GET', 'index.php');
		$this->assertSame(1, $crawler->filter('#livesearch-eye')->count());
		$this->assertSame(1, $crawler->filter('#livesearch-eye i.fa-eye')->count());
		$this->assertSame(0, $crawler->filter('script[src*="jquery.eye"]')->count());
		$this->assertSame(0, $crawler->filter('link[href*="jquery.eye"]')->count());

		// The PM recipient autocomplete uses the class expected by live_search.js.
		$crawler = self::request('GET', "ucp.php?i=pm&mode=compose&sid={$this->sid}");
		$this->assertSame(1, $crawler->filter('input.user-live-search_pm')->count());

		// Empty queries must not return the whole board.
		self::request('GET', 'livesearch/topic/0/0/0?q=', array(), false);
		$this->assertSame('[]', trim(self::get_content()));

		// Search results are a JSON array; the payload stays percent-encoded.
		self::request('GET', 'livesearch/topic/0/0/0?q=' . rawurlencode('%3Cimg'), array(), false);
		$response = self::get_content();
		$data = json_decode($response, true);

		$this->assertIsArray($data);
		$this->assertNotEmpty($data);
		$this->assertStringContainsString('%3Cimg', $response);
		$this->assertStringNotContainsString('<img', $response);

		// Topic search is case-insensitive.
		$this->create_topic(2, 'Posts merging', 'Live search case test.');
		self::request('GET', 'livesearch/topic/0/0/0?q=posts', array(), false);
		$data = json_decode(self::get_content(), true);
		$this->assertNotEmpty($data);
		$this->assertSame('Posts merging', $data[0][0]);

		// The SQL injection payload must not be accepted as a route parameter.
		self::request('GET', 'livesearch/usertopic/0/0/0%20OR%201%3D1', array(), false);
		$this->assertSame(404, self::$client->getResponse()->getStatus());

		// A numeric author id still works.
		self::request('GET', 'livesearch/usertopic/0/0/0', array(), false);
		$this->assertSame(200, self::$client->getResponse()->getStatus());

		self::request('GET', 'livesearch/userpost/0/0/0', array(), false);
		$this->assertSame(200, self::$client->getResponse()->getStatus());

		// Other JSON endpoints use the same array format.
		self::request('GET', 'livesearch/forum/0/0/0?q=' . rawurlencode('Your'), array(), false);
		$this->assertNotEmpty(json_decode(self::get_content(), true));

		// The MCP dialog limits the forum search to its selectable destinations.
		self::request('GET', 'livesearch/forum/0/0/0?q=' . rawurlencode('Your') . '&forum_ids=999', array(), false);
		$this->assertSame('[]', trim(self::get_content()));

		// Only the requested destination is returned.
		self::request('GET', 'livesearch/forum/0/0/0?q=' . rawurlencode('Your') . '&forum_ids=2', array(), false);
		$data = json_decode(self::get_content(), true);
		foreach ($data as $row)
		{
			$this->assertSame('2', $row[1]);
		}

		// An empty destination list disables the results entirely.
		self::request('GET', 'livesearch/forum/0/0/0?q=' . rawurlencode('Your') . '&forum_ids=', array(), false);
		$this->assertSame('[]', trim(self::get_content()));

		self::request('GET', 'livesearch/user/0/0/0?q=admin', array(), false);
		$rows = json_decode(self::get_content(), true);
		$this->assertNotEmpty($rows);

		$contact_urls = array();
		foreach ($rows as $row)
		{
			foreach (array_slice($row, 2) as $contact)
			{
				$contact_urls[] = $contact[2];
			}
		}
		$this->assertNotEmpty($contact_urls);
		$contact_urls = implode(' ', $contact_urls);

		$this->assertStringContainsString('mode=viewprofile&u=', $contact_urls);
		$this->assertStringContainsString('i=pm&mode=compose&u', $contact_urls);
		$this->assertStringNotContainsString('&amp;', $contact_urls);

		self::request('GET', 'livesearch/group/0/0/0?q=admin', array(), false);
		$this->assertNotEmpty(json_decode(self::get_content(), true));
	}

	public function test_locked_forums_are_hidden()
	{
		$this->login();
		$this->admin_login();

		$forum_name = 'Live search locked forum ' . uniqid();
		$topic_title = 'Live search locked topic ' . uniqid();

		$crawler = self::request('GET', "adm/index.php?i=acp_forums&mode=manage&sid={$this->sid}");
		$form = $crawler->selectButton('addforum')->form(array(
			'forum_name'	=> $forum_name,
		));
		$crawler = self::submit($form);
		$form = $crawler->selectButton('update')->form(array(
			'forum_perm_from'	=> 2,
		));
		self::submit($form);

		$db = $this->get_db();
		$result = $db->sql_query('SELECT forum_id FROM ' . FORUMS_TABLE . " WHERE forum_name = '" . $db->sql_escape($forum_name) . "'");
		$forum_id = (int) $db->sql_fetchfield('forum_id');
		$db->sql_freeresult($result);
		$this->assertGreaterThan(0, $forum_id);

		$this->create_topic($forum_id, $topic_title, 'Locked forum topic body.');

		$db->sql_query('UPDATE ' . FORUMS_TABLE . "
			SET forum_password = '" . $db->sql_escape($this->get_passwords_manager()->hash('live_search_password')) . "'
			WHERE forum_id = " . (int) $forum_id);
		$this->purge_cache();

		// The forum stays hidden until its password is entered in this session.
		self::request('GET', 'livesearch/topic/0/0/0?q=' . rawurlencode($topic_title), array(), false);
		$this->assertSame('[]', trim(self::get_content()));

		self::request('GET', 'livesearch/forum/0/0/0?q=' . rawurlencode($forum_name), array(), false);
		$this->assertSame('[]', trim(self::get_content()));

		$sql = 'INSERT INTO ' . FORUMS_ACCESS_TABLE . ' ' . $db->sql_build_array('INSERT', array(
			'forum_id'		=> (int) $forum_id,
			'user_id'		=> 2,
			'session_id'	=> (string) $this->sid,
		));
		$db->sql_query($sql);

		self::request('GET', 'livesearch/topic/0/0/0?q=' . rawurlencode($topic_title), array(), false);
		$data = json_decode(self::get_content(), true);
		$this->assertNotEmpty($data);
		$this->assertSame($topic_title, $data[0][0]);

		self::request('GET', 'livesearch/forum/0/0/0?q=' . rawurlencode($forum_name), array(), false);
		$this->assertNotEmpty(json_decode(self::get_content(), true));
	}

	public function test_user_topics_page_is_rendered()
	{
		$this->login();

		$topic_title = 'Live search user topics ' . uniqid();
		$this->create_topic(2, $topic_title, 'User topics page body.');

		self::request('GET', 'livesearch/usertopic/0/0/2', array(), false);
		$this->assertSame(200, self::$client->getResponse()->getStatus());

		$content = self::get_content();
		$this->assertStringContainsString($topic_title, $content);
		$this->assertStringNotContainsString('FOUND_SEARCH_MATCHES', $content);
	}
}
