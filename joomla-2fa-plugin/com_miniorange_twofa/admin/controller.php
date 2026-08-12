<?php

/**
 * @package     Joomla.Component
 * @subpackage  com_miniorange_twofa
 * @author      miniOrange Security Software Pvt. Ltd.
 * @copyright   Copyright (C) 2015 miniOrange (https://www.miniorange.com)
 * @license     GNU General Public License version 3; see LICENSE.txt
 * @contact     info@xecurify.com
 */

// No direct access
defined('_JEXEC') or die;
use Joomla\CMS\MVC\Controller\BaseController;

/**
 * Class Miniorange_Controller
 *
 * @since  1.6
 */
class Miniorange_TwofaController extends BaseController
{
	// phpcs:disable Joomla.NamingConventions.ValidVariableName

	/**
	 * The default view name.
	 *
	 * @var    string
	 */
	protected $default_view = 'account_setup';
	// phpcs:enable
}
