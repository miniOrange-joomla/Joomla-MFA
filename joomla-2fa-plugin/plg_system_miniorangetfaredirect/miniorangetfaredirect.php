<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  plg_system_miniorangetfaredirect
 * @author      miniOrange Security Software Pvt. Ltd.
 * @copyright   Copyright (C) 2015 miniOrange (https://www.miniorange.com)
 * @license     GNU General Public License version 3; see LICENSE.txt
 * @contact     info@xecurify.com
 */



defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Filesystem\File;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\User\UserHelper;
use Joomla\CMS\String\PunycodeHelper;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Session\Session;
use Joomla\CMS\HTML\HTMLHelper;


jimport('miniorangetfa.utility.commonUtilitiesTfa');
include_once JPATH_SITE . DIRECTORY_SEPARATOR . 'administrator' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'DbHelper.php';
require_once JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'Mo_tfa_utility.php';

/**
 * Plugin class for miniorangetfa redirect handling.
 *
 * @since  1.6
 */


class PlgSystemMiniorangetfaredirect extends CMSPlugin
{
	public function onAfterRender()
	{
		$app = Factory::getApplication();
		$body = $app->getBody();
		$user = Factory::getUser();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$get = ($input && $input->get) ? $input->get->getArray() : [];
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$userId = $user->id;

		$encryptedUserId = commonUtilitiesTfa::encrypt($userId);
		$settings = commonUtilitiesTfa::getMoTfaSettings();
		$enableOtpLogin = isset($settings['enable_tfa_passwordless_login']) ? (int) $settings['enable_tfa_passwordless_login'] : 0;

		if ($enableOtpLogin === 1 && $app->isClient('site'))
		{
			$buffer = $app->getBody();

			$customStyle = '<style>
                .mo-hide {
                    display: none !important;
                }
            </style>';
			$buffer = str_replace('</head>', $customStyle . '</head>', $buffer);
			$customScript = '<script>
                document.addEventListener("DOMContentLoaded", function() {
                    document.querySelectorAll(".mod-login").forEach(function(form) {
                        form.querySelector(".mod-login__password")?.classList.add("mo-hide");
                        form.querySelector("#form-login-password")?.classList.add("mo-hide");
                        // Hide all submit buttons inside the form
                        form.querySelectorAll("button[type=submit], input[type=submit]").forEach(function(btn){
                            btn.classList.add("mo-hide");
                        });
                    });
                });
            </script>';

			$buffer = str_replace('</body>', $customScript . '</body>', $buffer);

			if (stristr($buffer, "user.login"))
			{
				$customButtons = '
                <div style="margin-bottom: 10px;">
                    <button type="button" class="btn-primary btn-login-2fa" style="display: block; width: 100%; text-align: center; padding: 10px;color: #fff; text-decoration: none; border-radius: 5px; font-size: 16px; margin-bottom: 8px;" onclick="loginWithTfa(this)">
                        Login with 2FA
                    </button>
                    <a href="javascript:void(0);" 
                    onclick="
                        var form = this.closest(\'form\');
                        if(form){
                            form.querySelector(\'.mod-login__password\')?.classList.remove(\'mo-hide\');
                            form.querySelector(\'#form-login-password\')?.classList.remove(\'mo-hide\');
                            // Show all submit buttons inside the form
                            form.querySelectorAll(\'button[type=submit], input[type=submit]\').forEach(function(btn){
                                btn.classList.remove(\'mo-hide\');
                            });
                        }
                        this.style.display=\'none\';
                        document.querySelector(\'.btn-login-2fa\')?.classList.add(\'mo-hide\');
                    "                       
                    class="btn-primary" style="display: block; width: 100%; text-align: center; padding: 10px;color: #fff; text-decoration: none; border-radius: 5px; font-size: 16px;">
                        Login with Password
                    </a>
                </div>
                <script>
                function loginWithTfa(btn) {
                    var form = btn.closest(\'form\');
                    if (form) {
                        // Add hidden inputs for TFA login and new login flag
                        var tfaInput = document.createElement(\'input\');
                        tfaInput.type = \'hidden\';
                        tfaInput.name = \'tfa_login\';
                        tfaInput.value = \'1\';
                        form.appendChild(tfaInput);

                        var newLoginInput = document.createElement(\'input\');
                        newLoginInput.type = \'hidden\';
                        newLoginInput.name = \'new_login\';
                        newLoginInput.value = \'1\';
                        form.appendChild(newLoginInput);

                        form.submit();
                    }
                }
                </script>';

				$pattern = '/(<button[^>]*>.*Log In.*<\/button>)/i';
				$replacement = $customButtons . '$1';
				$buffer = preg_replace($pattern, $replacement, $buffer);
			}

			$app->setBody($buffer);
		}

		if (!isset($post['mojsp_feedback']))
		{
			$settings = commonUtilitiesTfa::getTfaSettings();
			$change2FAMethod = isset($settings['enable_change_2fa_method']) && $settings['enable_change_2fa_method'] == 1;
			$enabledTfa     = isset($settings['tfa_enabled']) && $settings['tfa_enabled'] == 1;
			$details = commonUtilitiesTfa::getCustomerDetails();
			$noOfUsers = commonUtilitiesTfa::checkMoTfaUsers();
			$isLicenseExpired = commonUtilitiesTfa::checkIsLicenseExpired();
			$licenseExp = strtotime($details['licenseExpiry']);
			$licenseExp = $licenseExp === false || $licenseExp <= -62169987208 ? "-" : date("F j, Y, g:i a", $licenseExp);
			$config = Factory::getConfig();
			$siteName = $config->get('sitename');

			// Allow TFA for demo accounts and expired licenses
			if (false && $user->id != 0 && ($isLicenseExpired['LicenseExpired'] || $isLicenseExpired['LicenseExpiry']))
			{
				commonUtilitiesTfa::_cuc();
				$planName = "Joomla 2FA";

				if ($isLicenseExpired['LicenseExpired'])
				{
					$msg = "Your license for <b>miniOrange</b> <b>" . $planName . "</b> plan has expired on " . $licenseExp . ". If you want to renew your license please reach out to us at ";
				}

				if ($isLicenseExpired['LicenseExpiry'])
				{
					$msg = "Your license for <b>miniOrange</b> <b>" . $planName . "</b> plan is going to expire on " . $licenseExp . ". If you want to renew your license please reach out to us at ";
				}

				$message = '<div class="background_color_update_message ms-auto" style=" display:block;color:red;background-color:rgba(251, 232, 0, 0.15); border:solid 1px rgba(255, 0, 9, 0.36);padding: 10px ;margin: 10px ;">
                ' . $msg . ' <a style="color:red;" href="mailto:joomlasupport@xecirify.com"><strong>joomlasupport@xecurify.com</strong></a>
                </div>';
				$upgradeMessage = '<div class="container-fluid container-main">' . $message;
				$body = str_replace('<div class="container-fluid container-main">', $upgradeMessage, $body);
				$app->setBody($body);
			}

			$jLanguage = $app->getLanguage();
			$jLanguage->load('plg_system_miniorangetfaredirect', JPATH_ADMINISTRATOR, 'en-GB', true, true);
			$jLanguage->load('plg_system_updatenotification', JPATH_ADMINISTRATOR, null, true, false);

			if ($user->id != 0 && $noOfUsers != '0' && $noOfUsers >= $details['no_of_users'])
			{
				if (stristr($body, 'content') && !isset($get['option']))
				{
					$msg = Text::_('PLG_SYSTEM_MINIORANGETFAREDIRECT_USERLIMIT_MSG');

					$message = '<div class="background_color_update_message ms-auto" style=" display:block;color:red;background-color:rgba(251, 232, 0, 0.15); border:solid 1px rgba(255, 0, 9, 0.36);padding: 10px ;margin: 10px ;">
                    ' . $msg . ' <a style="color:red;" href="mailto:joomlasupport@xecirify.com"><strong>joomlasupport@xecurify.com</strong></a>
                    </div>';
					$upgradeMessage = '<div class="container-fluid container-main">' . $message;
					$body = str_replace('<div class="container-fluid container-main">', $upgradeMessage, $body);
					$app->setBody($body);
				}
			}

			if ($change2FAMethod && $enabledTfa)
			{
				if (stristr($body, "com-users-profile__edit profile-edit"))
				{
						$label = "Reset TFA";

						$linkPosition = '
                        <div class="com-users-methods-list-method com-users-methods-list-method-name-totp mx-1 my-3 card ">
                            <div class="com-users-methods-list-method-header card-header  d-flex flex-wrap align-items-center gap-2">
                                <div class="com-users-methods-list-method-title flex-grow-1 d-flex flex-column">
                                    <h2 class="h4 p-0 m-0 d-flex gap-3 align-items-center">
                                        <span class="me-1 flex-grow-1">Second-factor Authentication</span>
                                    </h2>
                                </div>
                            </div>
                            <div class="com-users-methods-list-method-records-container card-body">
                                <div class="com-users-methods-list-method-info my-1 pb-1 small text-muted">
                                        Re-configure or change your TFA method              
                                </div>
                                <div class="com-users-methods-list-method-addnew-container border-top pt-2">
                                <form name="f" method="post" id="usertfa_resetform" action="#"> 
                                    <button type=submit name="user_tfa_reset" value="method.reset"  class="btn btn-dark" style="padding:0.4rem 1rem" id="moresetbtn">' . $label . '</button>
                                    <input type="hidden" name="tfauser_id" value="' . $user->id . '">
                                    <input type="hidden" name="task" value="tfa_reset" />        
                                </form>
                                </div>
                            </div>
                        
                        </div>';

						$body = str_replace('<div class="com-users-profile__edit-submit control-group">',
							$linkPosition . '<div class="com-users-profile__edit-submit control-group">', $body
						);

						$app->setBody($body);
				}
			}

			if (stristr($body, "com-users-profile__edit profile-edit") && $enabledTfa)
			{
				if (stristr($body, "com-users-profile__multifactor"))
				{
					$hideMultifactorScript = '<script>

                    document.addEventListener("DOMContentLoaded", function(){
                        jQuery(".com-users-methods-list").css("display", "none");
                        jQuery(".com-users-profile__multifactor").css("display", "none");
                    });
                    </script>';
					$body = $app->getBody();
					$body = str_replace('</body>', $hideMultifactorScript . '</body>', $body);
					$app->setBody($body);
				}
			}

				$linkPosition = '<script src = "' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me\js\jquery-1.9.1.js"></script>
                <script src = "' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me\js\jquery.flash.js"></script>
                <p><input type="hidden" id="miniorange_rba_attributes" name="miniorange_rba_attributes" value=""/></p>

                <script type="application/javascript" src="' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me/js/ua-parser.js" ></script>
                <script type="application/javascript" src="' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me/js/client.js " ></script>
                <script type="application/javascript" src="' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me/js/device_attributes.js" ></script>
                <script type="application/javascript" src="' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me/js/swfobject.js" ></script>
                <script type="application/javascript" src="' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me/js/fontdetect.js" ></script>
                <script type="application/javascript" src="' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me/js/murmurhash3.js" ></script>
                <script type="application/javascript" src="' . Uri::root() . 'administrator\components\com_miniorange_twofa\assets\js\remember_me/js/miniorange-fp.js" ></script>
                ';
				$body = $app->getBody();
				$body = str_replace('Log in</button>', 'Log in</button>' . $linkPosition, $body);
				$app->setBody($body);
		}

	}

	public function onAfterRoute()
	{
		$app = Factory::getApplication();
		$name = $app->getName();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$get = ($input && $input->get) ? $input->get->getArray() : [];

		if (array_key_exists('tfa_login', $get))
		{
			$currentUser = Factory::getUser($get['tfa_login']);
			$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
			$salt = random_bytes(random_int(10, 50));

			$salt = bin2hex($salt);
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $salt);

			if (!array_key_exists('user', $get) || $get['user'] != $row['transactionId'])
			{
				return;
			}

			PluginHelper::importPlugin('user');
			$options = array();
			$options['action'] = 'core.login.admin';
			$options['group'] = 'Public Backend';
			$options['autoregister'] = false;
			$options['entry_url'] = '/administrator/index.php';
			$response = [
				'username'       => $currentUser->username,
				'language'       => '',
				'email'          => $currentUser->email,
				'password_clear' => '',
				'fullname'       => '',
			];
			$session = Factory::getSession();
			$session->set('tfa_verified', 'yes');
			$result = $app->triggerEvent('onUserLogin', array($response, $options));

			if (in_array(false, $result))
			{
				$app->logout($currentUser->id);
			}

			$app->redirect(Uri::base() . 'index.php');
		}

		if (isset($get['motfausers']))
		{
			$session = Factory::getSession();

			if (isset($get['admin']) && $get['admin'] == 1)
			{
				$session->clear('steps');
				$app->redirect(Uri::root() . "index.php?option=com_miniorange_twofa&view=miniorange_twofa&userId=" . $get['motfausers'] . '&admin=1');
			}

			$app->redirect(Uri::root() . "index.php?option=com_miniorange_twofa&view=miniorange_twofa&userId=" . $get['motfausers']);
		}

		if (isset($post['tfa_login']) && $post['tfa_login'] == '1')
		{
			// Get the username from the form
			$username = isset($post['username']) ? $post['username'] : '';

			if (!$username)
			{
				$app->enqueueMessage('Please enter your username to proceed with login.', 'error');
				$app->redirect(Uri::root() . 'index.php?option=com_users&view=login');

				return;
			}

			// Get user by username
			$user = Factory::getUser($username);

			if (!$user || !$user->id)
			{
				$app->enqueueMessage('No account found with the given username.', 'error');
				$app->redirect(Uri::root() . 'index.php?option=com_users&view=login');

				return;
			}

			// Clear session if new login
			if (isset($post['new_login']) && $post['new_login'] == '1')
			{
				$session = Factory::getSession();
				$session->clear('steps');
				$session->clear('motfa');
				$session->clear('passwordless_validated');
				$session->clear('tfa_tx_id');
			}

			$settings = commonUtilitiesTfa::getTfaSettings();
			$username = is_array($user) ? $user['username'] : $user->username;
			$tfaUid = UserHelper::getUserId($username);

			// Check if TFA login is being attempted and if user's role is allowed
			$enablePasswordlessLogin = isset($settings['enable_tfa_passwordless_login']) ? (bool) $settings['enable_tfa_passwordless_login'] : false;

			if (isset($post['tfa_login']) && $post['tfa_login'] == '1' && $enablePasswordlessLogin)
			{
				$allowedRoles = isset($settings['mo_tfa_for_roles']) ? $settings['mo_tfa_for_roles'] : '';

				if (!empty($allowedRoles))
				{
					// Get all user's groups
					$db = MoTfaDb::getDb();
					$query = $db->getQuery(true)
						->select('DISTINCT g.id, g.title')
						->from($db->quoteName('#__user_usergroup_map', 'm'))
						->join('INNER', $db->quoteName('#__usergroups', 'g') . ' ON g.id = m.group_id')
						->where($db->quoteName('m.user_id') . ' = ' . $db->quote($tfaUid));
					$db->setQuery($query);
					$userGroups = $db->loadObjectList();

					if (empty($userGroups))
					{
						return false;
					}

					// Convert allowed roles to array
					$allowedRoleArray = is_string($allowedRoles)
						? (json_decode($allowedRoles, true) ?: array_map('trim', explode(',', $allowedRoles)))
						: (array) $allowedRoles;

					$groupTitles = [];

					foreach ($userGroups as $group)
					{
						$groupTitles[] = $group->title;
					}

					$userHasAllowedRole = in_array('ALL', $allowedRoleArray);

					if (!$userHasAllowedRole)
					{
						foreach ($userGroups as $group)
						{
							if (in_array($group->title, $allowedRoleArray))
							{
								$userHasAllowedRole = true;
								break;
							}
						}
					}

					if (!$userHasAllowedRole)
					{
						$app->enqueueMessage('Your role is blocked. Please use your username and password.', 'error');
						$app->redirect(Uri::root() . 'index.php?option=com_users&view=login');

						return;
					}
				}
			}

			// Get session and clear all TFA related data
			$session = Factory::getSession();
			$session->clear('tfa_verified');
			$session->clear('tfa_user_id');
			$session->clear('tfa_username');
			$session->clear('tfa_attempt_time');
			$session->clear('steps');
			$session->clear('motfa');
			$session->clear('mo_tfa_message');
			$session->clear('change2FAEnabled');
			$session->clear('tfa_tx_id');

			// Set up new session data
			$session->set('tfa_user_id', $user->id);
			$session->set('tfa_username', $username);
			$session->set('tfa_attempt_time', time());

			// Redirect to TFA page
			$app->redirect(Uri::root() . "index.php?option=com_miniorange_twofa&view=miniorange_twofa&userId=" . commonUtilitiesTfa::encrypt($user->id));
			exit;
		}
	}


	public function onAfterInitialise()
	{
		$doc = Factory::getApplication()->getDocument();

		if ($doc instanceof HtmlDocument)
		{
			$doc->getWebAssetManager()->useScript('jquery');
		}

		$path = JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'Mo_tfa_customer_setup.php';

		if (file_exists($path))
		{
			require_once JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'Mo_tfa_customer_setup.php';
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$get = ($input && $input->get) ? $input->get->getArray() : [];
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$result = array();

		foreach (MoTfaDb::getDb()->getTableList() as $table)
		{
			if (strpos($table, 'miniorange_tfa_customer_details') !== false)
			{
				$result = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_tfa_customer_details');
				break;
			}
		}

		$user = Factory::getUser();

		if (isset($post['task']) && $post['task'] == 'tfa_reset' && isset($post['user_tfa_reset']) && $post['user_tfa_reset'] == 'method.reset')
		{
			$userId = $post['tfauser_id'];
			$session = Factory::getSession();
			$session->set('steps', 'three');
			$moTfa = array('inline' => array('whoStarted' => Factory::getUser($userId),'status' => 'attempted'));
			$session->set('motfa', $moTfa);
			$session->set('mo_tfa_message', '');
			$session->set('change2FAEnabled', 'TRUE');

			if ($app->isClient('site'))
			{
				header("Location:" . Uri::root() . "index.php?option=com_miniorange_twofa&view=miniorange_twofa&motfausers=" . commonUtilitiesTfa::encrypt($userId));
			}
			else
			{
				header("Location:" . Uri::root() . "index.php?option=com_miniorange_twofa&view=miniorange_twofa&motfausers=" . commonUtilitiesTfa::encrypt($userId) . '&admin=1');
			}

			exit();
		}

		if (isset($post['mojsp_feedback']) || isset($post['mojspfree_skip_feedback']))
		{
			$isAdmin = method_exists($app, 'isClient') ? $app->isClient('administrator') : $app->isAdmin();

			if (!$isAdmin || $user->guest || !$user->authorise('core.manage', 'com_installer') || !Session::checkToken())
			{
				return;
			}

			$db = MoTfaDb::getDb();
			$config = Factory::getConfig();
			$adminEmail = $config->get('mailfrom');
			$adminPhone = '';
			$tfaTableExists = false;

			foreach ($db->getTableList() as $table)
			{
				if (strpos($table, 'miniorange_tfa_customer_details') !== false)
				{
					$tfaTableExists = true;
					break;
				}
			}

			$radio = isset($post['deactivate_plugin']) ? $post['deactivate_plugin'] : '';
			$data = isset($post['query_feedback']) ? $post['query_feedback'] : '';
			$feedbackEmail = isset($post['feedback_email']) ? $post['feedback_email'] : '';

			if ($tfaTableExists)
			{
				$query = $db->getQuery(true);
				$query->update($db->quoteName('#__miniorange_tfa_customer_details'))
					->set($db->quoteName('fid') . ' = 1')
					->where($db->quoteName('id') . ' = 1');
				$db->setQuery($query);
				$db->execute();

				$query = $db->getQuery(true);
				$query->select(array('*'));
				$query->from($db->quoteName('#__miniorange_tfa_customer_details'));
				$query->where($db->quoteName('id') . ' = 1');
				$db->setQuery($query);
				$customerResult = $db->loadAssoc();

				if (!empty($customerResult['email']))
				{
					$adminEmail = $customerResult['email'];
				}

				$adminPhone = isset($customerResult['admin_phone']) ? $customerResult['admin_phone'] : '';
			}

			$data1 = $radio . ' : ' . $data;

			if (!isset($post['mojspfree_skip_feedback']) && file_exists(JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'Mo_tfa_utility.php'))
			{
				$customer = new Mo_Tfa_Customer;
				$customer->submitFeedbackForm($adminEmail, $adminPhone, $data1, $feedbackEmail);
			}

			$installerPath = JPATH_SITE . DIRECTORY_SEPARATOR . 'libraries' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Installer' . DIRECTORY_SEPARATOR . 'Installer.php';

			if (!class_exists('Joomla\\CMS\\Installer\\Installer') && file_exists($installerPath))
			{
				require_once $installerPath;
			}

			$installer = new Installer;

			if (method_exists($installer, 'setDatabase'))
			{
				$installer->setDatabase($db);
			}

			if (isset($post['result']) && is_array($post['result']))
			{
				foreach ($post['result'] as $fbkey)
				{
					$types = Mo_Tfa_Utilities::loadDBValues('#__extensions', 'loadColumn', 'type', 'extension_id', $fbkey);

					foreach ($types as $type)
					{
						if ($type)
						{
							$installer->uninstall($type, $fbkey, 0);
						}
					}
				}
			}

			$app->enqueueMessage('Package uninstalled successfully.', 'message');
			$app->redirect('index.php?option=com_installer&view=manage');

			return;
		}

		$downloadBackupCode = isset($get['download_backup_code']) ? $get['download_backup_code'] : 'No';
		$generateBackupCodes = isset($get['generate_backup_codes']) ? $get['generate_backup_codes'] : 'No';
		$isUserDeletedFromJoomla = isset($post['task']) ? $post['task'] : '';
		$currentUid = isset($post['cid']) ? $post['cid'] : '';

		/*
		 *  Delete the user from server and from joomla database '#__miniorange_tfa_users' if user has been deleted from the Joomla '#__users' table
		 */
		if ($isUserDeletedFromJoomla == 'users.delete')
		{
			if (array($currentUid))
			{
				$currentUid = $currentUid[0];
			}

			// Get user email using current_user_id
			$email = commonUtilitiesTfa::get_user_details($currentUid[0]);
			$email = isset($email['email']) ? $email['email'] : '';

			if (!empty($email))
			{
				/*
				 * Delete user from joomla database and from server iff status of tfa method is active
				 */
				$checkActiveTfaMethod = commonUtilitiesTfa::check_active_tfa_method($email);
				$checkActiveTfaMethod = isset($checkActiveTfaMethod['status_of_motfa']) ? $checkActiveTfaMethod['status_of_motfa'] : '';

				if ($checkActiveTfaMethod == 'active')
				{
					// Delete the user from server if user has deleted from the Joomla
					commonUtilitiesTfa::delete_user_from_server($email);

					// Delete user from joomla database - '#__miniorange_tfa_users'
					commonUtilitiesTfa::delete_data_from_joomla_database($email);
				}
			}
		}

		if ($downloadBackupCode == 'downloadbkpcode')
		{
			commonUtilitiesTfa::downloadTxtFile();
		}

		// Generate the backup codes.
		if ($generateBackupCodes == 'generateBackupCodes')
		{
			$randomString = commonUtilitiesTfa::generateBackupCodes();
			$backupCodes = implode(',', $randomString);
			commonUtilitiesTfa::saveInFile($backupCodes);
			$app->enqueueMessage(Text::_('PLG_SYSTEM_MINIORANGETFAREDIRECT_BACKUP'), 'success');
			$app->redirect('index.php?option=com_miniorange_twofa&tab-panel=login_settings');
		}

		if (isset($post['mojsp_feedback']) || isset($post['mojspfree_skip_feedback']))
		{
			return;
		}

		$customerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if ($customerRegistered)
		{
			require_once JPATH_ROOT . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'miniorangetfa' . DIRECTORY_SEPARATOR . 'miniorange_form_handler.php';
			require_once JPATH_ROOT . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'miniorangetfa' . DIRECTORY_SEPARATOR . 'moutility.php';
			require_once JPATH_ROOT . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'miniorangetfa' . DIRECTORY_SEPARATOR . 'curl.php';
			require_once JPATH_ROOT . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'miniorangetfa' . DIRECTORY_SEPARATOR . 'constants.php';

			if (isset($post) && !empty($post))
			{
				// Check for Blocked Email domains and Country codes.
				commonUtilitiesTfa::user_email_phone_check($post, $get);

				if (!isset($post['option1']))
				{
					$post['option1'] = 'First_time_allowed';
				}

				if (!isset($post['task']))
				{
					$post['task'] = 'allowed_first_time';
				}

				$requestedUri = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";

				$errors = null;
				$extraData = null;
				$registrationOtpType = isset($result['registration_otp_type']) ? $result['registration_otp_type'] : '';
				$formResendClick     = isset($post['form_resend_click']) ? $post['form_resend_click'] : 0;

				// Convert form Registration
				if (isset($get['task']) && $get['task'] == 'submit' && isset($post['cf']['form_id']) && $post['cf']['form_id'] == 1 && $post['option1'] != 'miniorange-validate-otp-form')
				{
					$username     = isset($post['cf']['username']) ? $post['cf']['username'] : '';
					$email        = isset($post['cf']['email']) ? $post['cf']['email'] : '';
					$phoneNumber = isset($post['cf']['phone']) ? $post['cf']['phone'] : '';
					$password     = isset($post['cf']['password']) ? $post['cf']['password'] : '';
				}
				// Chrono Form Registration
				elseif (isset($post['__cf_token']) && $post['option1'] != 'miniorange-validate-otp-form')
				{
					$username     = isset($post['username']) ? $post['username'] : '';
					$email        = isset($post['email']) ? $post['email'] : '';
					$phoneNumber = isset($post['phone']) ? $post['phone'] : '';
					$password     = isset($post['password']) ? $post['password'] : '';
				}
				// Joomla default Registration Form
				elseif (($post['task'] == 'registration.register') && ($post['option1'] != 'miniorange-validate-otp-form'))
				{
					$username     = isset($post['jform']['username']) ? $post['jform']['username'] : '';
					$email        = isset($post['jform']['email1']) ? $post['jform']['email1'] : '';
					$phoneNumber = isset($post['jform']['profile']['phone']) ? $post['jform']['profile']['phone'] : '';
					$password     = isset($post['jform']['password1']) ? $post['jform']['password1'] : '';
				}
				// VirtueMart Registration Form
				elseif (($post['task'] == 'saveUser') && ($post['option'] == 'com_virtuemart')&& ($post['option1'] != 'miniorange-validate-otp-form'))
				{
					$username     = isset($post['username']) ? $post['username'] : '';
					$email        = isset($post['email']) ? $post['email'] : '';
					$phoneNumber = isset($post['phone_2']) ? $post['phone_2'] : '';
					$password     = isset($post['password']) ? $post['password'] : '';
				}
				// RS Registration Form
				elseif (isset($post['form']))
				{
					 $rsFormConfiguration = isset($result['rs_form_field_configuration']) ? json_decode($result['rs_form_field_configuration']) : array();

					foreach ($rsFormConfiguration as $key => $value)
					{
						if (($post['form']['formId'] == $key )&& ($post['option1'] != 'miniorange-validate-otp-form'))
						{
							$username     = isset($post['form'][$value[0]]) ? $post['form'][$value[0]] : '';
							$email        = isset($post['form'][$value[0]]) ? $post['form'][$value[0]] : '';
							$phoneNumber = isset($post['form'][$value[1]]) ? $post['form'][$value[1]] : '';
							$password     = isset($post['form'][$value[2]]) ? $post['form'][$value[2]] : '';
						}
					}
				}
				// Community Builder Registration Form
				elseif (isset($post['gid']) && isset($post['emailpass']) && strpos($requestedUri, 'cb-profile') && $post['option1'] != 'miniorange-validate-otp-form')
				{
					$username     = isset($post['username']) ? $post['username'] : '';
					$email        = isset($post['email']) ? $post['email'] : '';
					$phoneNumber = isset($post['cb_mobile']) ? $post['cb_mobile'] : '';
					$password     = isset($post['password']) ? $post['password'] : '';
				}

				$usernameExists  = isset($username) ? commonUtilitiesTfa::get_userid_from_username($username) : 0;
				$emailExists     = isset($email) ? commonUtilitiesTfa::get_userid_from_email($email) : 0;

				if (isset($username) && isset($email) && empty($usernameExists) && empty($emailExists))
				{
					PlgUserMiniorangetfa::startVerificationProcess($registrationOtpType, $username, $email, $errors, $phoneNumber, $password, $extraData, $formResendClick);
				}
			}

			Miniorange_Customer_Validation_Handle_form();
		}

	}

	public function onExtensionBeforeUninstall($id)
	{
		if ($this->tryShowUninstallFeedback((int) $id))
		{
			return true;
		}

		exit;
	}

	/**
	 * Determine whether the current request is an extension uninstall from com_installer.
	 *
	 * @param   \Joomla\CMS\Input\Input  $input  Application input object.
	 *
	 * @return  boolean
	 */
	private function isInstallerUninstallRequest($input)
	{
		if ($input->getCmd('option') !== 'com_installer')
		{
			return false;
		}

		$task = $input->getCmd('task');

		return in_array($task, ['manage.remove', 'remove'], true) || strpos((string) $task, 'remove') !== false;
	}

	/**
	 * Check whether an extension belongs to the miniOrange 2FA package.
	 *
	 * @param   int  $id  Extension ID.
	 *
	 * @return  boolean
	 */
	private function isMiniorangeExtension($id)
	{
		if ($id <= 0)
		{
			return false;
		}

		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true)
			->select($db->quoteName('element'))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('extension_id') . ' = ' . (int) $id);
		$db->setQuery($query);
		$element = strtolower((string) $db->loadResult());

		return $element !== '' && (strpos($element, 'miniorange') !== false || strpos($element, 'miniorangetfa') !== false);
	}

	/**
	 * Get uninstall feedback flag from customer details table.
	 *
	 * @return  int
	 */
	private function getUninstallFeedbackFlag()
	{
		$db = MoTfaDb::getDb();

		foreach ($db->getTableList() as $table)
		{
			if (strpos($table, 'miniorange_tfa_customer_details') === false)
			{
				continue;
			}

			$query = $db->getQuery(true)
				->select($db->quoteName('fid'))
				->from($db->quoteName('#__miniorange_tfa_customer_details'))
				->where($db->quoteName('id') . ' = 1');
			$db->setQuery($query);

			return (int) $db->loadResult();
		}

		return 0;
	}

	/**
	 * Resolve the email address to prefill on the uninstall feedback form.
	 *
	 * @return  string
	 */
	private function getUninstallFeedbackEmail()
	{
		$db = MoTfaDb::getDb();

		foreach ($db->getTableList() as $table)
		{
			if (strpos($table, 'miniorange_tfa_customer_details') === false)
			{
				continue;
			}

			$query = $db->getQuery(true)
				->select($db->quoteName('email'))
				->from($db->quoteName('#__miniorange_tfa_customer_details'))
				->where($db->quoteName('id') . ' = 1');
			$db->setQuery($query);
			$email = (string) $db->loadResult();

			if ($email !== '')
			{
				return $email;
			}

			break;
		}

		$config = Factory::getConfig();
		$mailFrom = (string) $config->get('mailfrom');

		if ($mailFrom !== '')
		{
			return $mailFrom;
		}

		$user = Factory::getUser();

		return (string) $user->email;
	}

	/**
	 * Show uninstall feedback form when needed.
	 *
	 * @param   int    $id     Extension ID being uninstalled.
	 * @param   mixed  $input  Application input object.
	 * @param   array  $post   POST data.
	 *
	 * @return  boolean  True to continue uninstall, false when feedback form was rendered.
	 */
	public function tryShowUninstallFeedback($id, $input = null, $post = null)
	{
		static $feedbackHandled = false;

		if ($feedbackHandled)
		{
			return true;
		}

		$app = Factory::getApplication();

		if (!$app->isClient('administrator'))
		{
			return true;
		}

		if ($input === null)
		{
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		}

		if ($post === null)
		{
			$post = ($input && $input->post) ? $input->post->getArray() : [];
		}

		if (isset($post['mojsp_feedback']) || isset($post['mojspfree_skip_feedback']))
		{
			return true;
		}

		if (!$this->isInstallerUninstallRequest($input))
		{
			return true;
		}

		$cid = $input->get('cid', [], 'array');

		if ($id > 0)
		{
			if (!$this->isMiniorangeExtension($id))
			{
				return true;
			}
		}
		else
		{
			$isMiniorangeUninstall = false;

			foreach ($cid as $extensionId)
			{
				if ($this->isMiniorangeExtension((int) $extensionId))
				{
					$isMiniorangeUninstall = true;
					break;
				}
			}

			if (!$isMiniorangeUninstall)
			{
				return true;
			}
		}

		if ($this->getUninstallFeedbackFlag() !== 0)
		{
			return true;
		}

		$feedbackHandled = true;
		$this->renderUninstallFeedbackForm($this->getUninstallFeedbackEmail(), $post, $id, $input);

		return false;
	}
	/**
	 * Render the plugin uninstall feedback form.
	 *
	 * @param   string  $feedbackEmail  Customer email for the feedback form.
	 * @param   array   $post           POST data.
	 * @param   int     $id             Extension ID being uninstalled.
	 * @param   mixed   $input          Application input object.
	 *
	 * @return  void
	 */
	private function renderUninstallFeedbackForm($feedbackEmail, $post, $id, $input = null)
	{
		$app = Factory::getApplication();

		if ($input === null)
		{
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		}

		$lang = Factory::getLanguage();
		$lang->load('plg_system_miniorangetfaredirect', JPATH_ADMINISTRATOR, null, true, true);
		$lang->load('plg_system_miniorangetfaredirect', JPATH_PLUGINS . '/system/miniorangetfaredirect', null, false, false);

		$deactivateReasons = [
			'Facing issues During Registration',
			'Does not have the features I am looking for?',
			'Not able to Configure',
			'I found a better plugin',
			'It is a temporary deactivation',
			'The plugin is not working',
			'Other Reasons:',
		];

		echo '<style>
			.mo-feedback-box {
				width: 35% !important;
				margin: 4% auto !important;
				padding: 15px !important;
				background-color: #f8f9fa !important;
			}
			.mo-feedback-box h1 {
				background-color: #00bfa5;
				color: white;
				padding: 10px;
				text-align: center;
				font-size: 20px;
				margin: -15px -15px 15px -15px;
			}
			.mo-feedback-box h3 {
				margin-bottom: 20px;
				font-size: 16px;
			}
			.mo-feedback-radio {
				margin: 8px 0;
				font-size: 14px;
			}
			.mo-feedback-radio input[type="radio"] {
				margin-right: 10px;
			}
			.mo-feedback-textarea {
				width: 100%;
				padding: 8px;
				margin: 15px 0;
				border: 1px solid #ddd;
				border-radius: 4px;
			}
			.mo-feedback-email {
				width: 100%;
				padding: 8px;
				margin: 15px 0;
				border: 1px solid #ddd;
				border-radius: 4px;
			}
			.mo-feedback-submit {
				width: 100%;
				padding: 10px;
				background-color: #00bfa5;
				color: white;
				border: none;
				border-radius: 4px;
				cursor: pointer;
				margin: 10px 0;
			}
			.mo-feedback-skip {
				text-align: center;
				margin-top: 10px;
			}
			.mo-feedback-skip button {
				background: none;
				border: none;
				color: #666;
				text-decoration: underline;
				cursor: pointer;
			}
		</style>';

		echo '<div class="mo-feedback-box">';
		echo '<h1>Feedback form for Joomla 2FA</h1>';
		echo '<form name="f" method="post" action="index.php" id="mojsp_feedback">';
		echo HTMLHelper::_('form.token');
		echo '<input type="hidden" name="option" value="com_installer"/>';
		echo '<input type="hidden" name="view" value="manage"/>';
		echo '<input type="hidden" name="task" value="manage.remove"/>';
		echo '<h3>' . Text::_('PLG_SYSTEM_MINIORANGETFAREDIRECT_UNINSTALL_DESC1') . '</h3>';
		echo '<input type="hidden" name="mojsp_feedback" value="mojsp_feedback"/>';
		echo '<div>';

		foreach ($deactivateReasons as $reason)
		{
			echo '<div class="mo-feedback-radio">';
			echo '<input type="radio" name="deactivate_plugin" value="' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '" required>';
			echo '<label for="' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</label>';
			echo '</div>';
		}

		echo '<textarea id="query_feedback" name="query_feedback" rows="4" class="mo-feedback-textarea" placeholder="Write your query here"></textarea>';
		echo '<div style="margin: 15px 0;">';
		echo '<label><strong>Email</strong><span style="color: #ff0000;">*</span>:</label>';
		echo '<input type="email" name="feedback_email" class="mo-feedback-email" required value="' . htmlspecialchars($feedbackEmail, ENT_QUOTES, 'UTF-8') . '" placeholder="Enter email to contact"/>';
		echo '</div>';

		$this->renderUninstallFeedbackHiddenResults($post, $id, $input);

		echo '<input type="submit" name="miniorange_feedback_submit" class="mo-feedback-submit" value="Submit"/>';
		echo '</div>';
		echo '</form>';
		echo '<form name="f" method="post" action="index.php" id="mojsp_feedback_form_close">';
		echo HTMLHelper::_('form.token');
		echo '<input type="hidden" name="option" value="com_installer"/>';
		echo '<input type="hidden" name="view" value="manage"/>';
		echo '<input type="hidden" name="task" value="manage.remove"/>';
		echo '<input type="hidden" name="mojspfree_skip_feedback" value="mojspfree_skip_feedback"/>';
		echo '<div class="mo-feedback-skip">';
		$this->renderUninstallFeedbackHiddenResults($post, $id, $input);
		echo '<button type="submit">Skip Feedback</button>';
		echo '</div>';
		echo '</form>';
		echo '</div>';

		echo '<script>
			document.querySelectorAll(\'input[name="deactivate_plugin"]\').forEach(function (radio) {
				radio.addEventListener(\'change\', function () {
					var reason = this.value;
					var queryField = document.getElementById(\'query_feedback\');

					if (!queryField) {
						return;
					}

					queryField.removeAttribute(\'required\');
					var placeholders = {
						\'Facing issues During Registration\': \'Can you please describe the issue in detail?\',
						\'Does not have the features I am looking for?\': \'Let us know what feature are you looking for\',
						\'Not able to Configure\': \'Not able to Configure? let us know so that we can improve the interface.\',
						\'I found a better plugin\': \'Can you please name that plugin which one you feel better?\',
						\'The plugin is not working\': \'Can you please let us know which plugin part you find not working?\',
						\'Other Reasons:\': \'Can you let us know the reason for deactivation?\'
					};

					queryField.setAttribute(\'placeholder\', placeholders[reason] || \'Write your query here\');

					if (reason === \'Other Reasons:\') {
						queryField.setAttribute(\'required\', \'required\');
					}
				});
			});
		</script>';
	}

	/**
	 * Render hidden result inputs for the uninstall feedback form.
	 *
	 * @param   array  $post  POST data.
	 * @param   int    $id    Extension ID being uninstalled.
	 *
	 * @return  void
	 */
	private function renderUninstallFeedbackHiddenResults($post, $id, $input = null)
	{
		$app = Factory::getApplication();

		if ($input === null)
		{
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		}

		$cid = [];

		if (isset($post['cid']) && is_array($post['cid']))
		{
			$cid = $post['cid'];
		}
		elseif (isset($post['result']) && is_array($post['result']))
		{
			$cid = $post['result'];
		}
		else
		{
			$cid = $input->get('cid', [], 'array');
		}

		if (!empty($cid))
		{
			foreach ($cid as $key)
			{
				echo '<input type="hidden" name="result[]" value="' . (int) $key . '">';
			}

			return;
		}

		if ((int) $id > 0)
		{
			echo '<input type="hidden" name="result[]" value="' . (int) $id . '">';
		}
	}

}
