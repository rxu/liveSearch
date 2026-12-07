<?php
/**
*
* @package livesearch
* @copyright (c) 2014 alg
* @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
*
*/

namespace alg\livesearch;

/**
* Main extension class for this extension.
*/
class ext extends \phpbb\extension\base
{
	/**
	* Check whether the extension can be enabled.
	*
	* @return bool|array True if the extension is enableable, an array
	*                    of error messages otherwise
	*/
	public function is_enableable()
	{
		if (!phpbb_version_compare(PHPBB_VERSION, '3.3.0', '>='))
		{
			return false;
		}

		// The pre-4.0 extension used another namespace, so it is a
		// separate extension. Its data has to be removed first, otherwise
		// the old and the new extension would share the same ACP module
		// and configuration.
		if ($this->container->get('ext.manager')->is_configured('alg/liveSearch'))
		{
			$lang = $this->container->get('language');
			$lang->add_lang('live_search', 'alg/livesearch');

			return array($lang->lang('LIVE_SEARCH_OLD_EXTENSION_INSTALLED'));
		}

		return true;
	}
}
