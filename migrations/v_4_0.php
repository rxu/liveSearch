<?php
/**
*
* @package livesearch 4.0
* @copyright (c) alg
* @license http://opensource.org/licenses/gpl-license.php GNU Public License
*
*/

namespace alg\livesearch\migrations;

class v_4_0 extends \phpbb\db\migration\migration
{
	/**
	* Check whether the migration is already applied.
	*
	* @return bool
	*/
	public function effectively_installed()
	{
		return isset($this->config['live_search']) && version_compare($this->config['live_search'], '4.0.0', '>=');
	}

	/**
	* Assign migration file dependencies.
	*
	* @return array
	*/
	static public function depends_on()
	{
		return array('\alg\livesearch\migrations\v_3_0');
	}

	public function update_data()
	{
		return array(
			array('config.update', array('live_search', '4.0.0')),

			// Remove the ACP module registered by the pre-4.0 namespace.
			array('if', array(
				array('module.exists', array('acp', 'ACP_LIVE_SEARCH', array(
					'module_basename'	=> '\alg\liveSearch\acp\acp_live_search_module',
					'module_langname'	=> 'ACP_LIVE_SEARCH_SETTINGS',
					'module_mode'		=> 'live_search',
					'module_auth'		=> 'ext_alg/liveSearch && acl_a_board',
					),
				)),
				array('module.remove', array('acp', 'ACP_LIVE_SEARCH', array(
					'module_basename'	=> '\alg\liveSearch\acp\acp_live_search_module',
					'module_langname'	=> 'ACP_LIVE_SEARCH_SETTINGS',
					'module_mode'		=> 'live_search',
					'module_auth'		=> 'ext_alg/liveSearch && acl_a_board',
					),
				)),
			)),
		);
	}
}
