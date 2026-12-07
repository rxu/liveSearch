<?php
/**
*
* @package livesearch 3.2
* @copyright (c) alg
* @license http://opensource.org/licenses/gpl-license.php GNU Public License
*
*/

namespace alg\livesearch\migrations;

/**
* This migration only stored the extension version in a config, which is
* obsolete now. The file is kept to preserve the migration chain of
* existing installations.
*/
class v_3_0 extends \phpbb\db\migration\migration
{
	/**
	* Assign migration file dependencies
	*
	* @return array Array of migration files
	* @static
	* @access public
	*/
	static public function depends_on()
	{
		return array('\alg\livesearch\migrations\v_2_2');
	}
}
