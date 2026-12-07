<?php
/**
*
* @package liveSearch
* @copyright (c) 2014 alg
* @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
*
*/

namespace alg\liveSearch;

/**
* Main extension class for this extension.
*/
class ext extends \phpbb\extension\base
{
	/**
	* Check whether the extension can be enabled.
	*
	* @return bool
	*/
	public function is_enableable()
	{
		return phpbb_version_compare(PHPBB_VERSION, '3.3.0', '>=');
	}
}
