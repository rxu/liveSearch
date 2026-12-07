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
			// The stored extension version is obsolete, the extension
			// version is defined in composer.json.
			array('config.remove', array('live_search')),
		);
	}

	public function revert_data()
	{
		return array(
			// Reversing config.remove would restore the obsolete config,
			// so delete it again when the extension data is removed.
			array('config.remove', array('live_search')),
		);
	}
}
