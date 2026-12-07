<?php
/**
 *
 * Live Search extension. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026, alg
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace alg\livesearch\tests\unit;

/**
 * @group unit
 */
class ext_test extends \phpbb_test_case
{
	/**
	* @param bool $old_installed Whether the old extension is configured
	* @return \alg\livesearch\ext
	*/
	protected function get_ext($old_installed)
	{
		$ext_manager = $this->createMock(\phpbb\extension\manager::class);
		$ext_manager->method('is_configured')
			->with('alg/liveSearch')
			->willReturn($old_installed);

		$lang = $this->createMock(\phpbb\language\language::class);
		$lang->method('lang')->willReturn('old extension installed');

		$container = new \phpbb_mock_container_builder();
		$container->set('ext.manager', $ext_manager);
		$container->set('language', $lang);

		return new \alg\livesearch\ext(
			$container,
			$this->createMock(\phpbb\finder::class),
			$this->createMock(\phpbb\db\migrator::class),
			'alg/livesearch',
			dirname(dirname(__DIR__)) . '/'
		);
	}

	public function test_is_enableable_with_old_extension_installed()
	{
		$this->assertSame(
			array('old extension installed'),
			$this->get_ext(true)->is_enableable()
		);
	}

	public function test_is_enableable_without_old_extension()
	{
		$this->assertTrue($this->get_ext(false)->is_enableable());
	}
}
