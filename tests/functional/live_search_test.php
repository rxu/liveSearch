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

		self::request('GET', 'livesearch/user/0/0/0?q=admin', array(), false);
		$this->assertNotEmpty(json_decode(self::get_content(), true));

		self::request('GET', 'livesearch/group/0/0/0?q=admin', array(), false);
		$this->assertNotEmpty(json_decode(self::get_content(), true));
	}
}
