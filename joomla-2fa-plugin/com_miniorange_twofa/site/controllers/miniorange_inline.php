<?php
/**
 * @package     Joomla.Component
 * @subpackage  com_miniorange_twofa
 * @author      miniOrange Security Software Pvt. Ltd.
 * @copyright   Copyright (C) 2015 miniOrange (https://www.miniorange.com)
 * @license     GNU General Public License version 3; see LICENSE.txt
 * @contact     info@xecurify.com
 */
defined('_JEXEC') or die;
jimport('miniorangetfa.utility.commonUtilitiesTfa');
jimport('miniorangetfa.utility.miniOrangeUser');
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Input\Input;
include_once JPATH_SITE . DIRECTORY_SEPARATOR . 'administrator' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'DbHelper.php';

class Miniorange_TwofaControllerminiorange_Inline extends FormController
{
	// phpcs:disable Joomla.NamingConventions.ValidFunctionName

	public function skipTwoFactor()
	{
		$session = Factory::getSession();
		$info    = $session->get('motfa');
		$currentUser = $info['inline']['whoStarted'];
		$details = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
		$activeMethod = is_null($details) ? 'NONE' : $details['active_method'];
		$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);

		if ($activeMethod != "NONE")
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'active_method', 'NONE');
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'inactive');
			$this->performLogin(true);
		}
		else
		{
			commonUtilitiesTfa::insertOptionOfUser($currentUser->username, $currentUser->id, 'NONE', 'active', $currentUser->email, $currentUser->email);
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'inactive');
			$this->performLogin(true);
		}
	}

	public function testing()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$email = $post['miniorange_registered_email'];
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = $info['inline']['whoStarted'];

		$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);

		if (is_array($row) && isset($row['id']) && $row['id'] == $currentUser->id)
		{
			commonUtilitiesTfa::updateMoTfaUser($currentUser->id, $email, $email, '');
		}
		else
		{
			commonUtilitiesTfa::insertMoTfaUser($currentUser->username, $currentUser->id, $email, $email, '');
		}

		 $user = new miniOrangeUser;
				$response = json_decode($user->challenge($currentUser->id, 'OOE', true));

		if ($response->status == 'SUCCESS')
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $response->txId);
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'one');
			$mo2faUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
			$session->set('steps', 'two');
			$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_OTP_SUCCESS_MSG') . $email . Text::_('COM_MINIORANGE_MSG_ENTER_OTP'));
			$session->set('mo_tfa_message_type', 'mo2f-message-status');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
		else
		{
			$session->set('mo_tfa_message', $response->message);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
	}

	public function pageTwoSubmit()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = $info['inline']['whoStarted'];
		$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);

		$response = $user->validate($currentUser->id, $post['Passcode'], null, null, true);
		$response = json_decode($response);

		if ($response->status == 'SUCCESS')
		{
			$customerDetails = commonUtilitiesTfa::getCustomerDetails();
			$email = $currentUser->email;

			if ($customerDetails['email'] != $email)
			{
				$userCreateResponse = json_decode($user->mo_create_user($currentUser->id, $currentUser->name));
			}

			if ($userCreateResponse->status == 'SUCCESS')
			{
				$mo2faUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
				$userTfaMethodUpdateResponse = json_decode($user->mo2f_update_userinfo($mo2faUserDetails['email'], 'OOE'));

				if ($userTfaMethodUpdateResponse->status == 'SUCCESS')
				{
					$session->set('steps', 'three');
					$session->set('mo_tfa_message', 'Your 2FA account is created successfully. Please complete the setup.');
					$session->set('mo_tfa_message_type', 'mo2f-message-status');
					commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'three');
					$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

					return;
				}
				else
				{
					$session->set('steps', 'three');
					$session->set('mo_tfa_message', $userTfaMethodUpdateResponse->message);
					$session->set('mo_tfa_message_type', 'mo2f-message-error');
					$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

					return;
				}
			}
		}
		else
		{
			$session->set('mo_tfa_message', $response->message);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
	}

	public function thirdStepSubmit()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = isset($info['inline']['whoStarted']) ? $info['inline']['whoStarted'] : '';
		$method = $post['miniorangetfa_method'];
		$session = Factory::getSession();
		$session->set('selected_2fa_method', $method);
		$savedMethod = $session->get('selected_2fa_method');
		$getResponse = commonUtilitiesTfa::get_user_on_server($currentUser->email);

		if (empty($post))
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}

		$tfaSettings = commonUtilitiesTfa::getMoTfaSettings();
		$enableBackupMethod = isset($tfaSettings['enable_backup_method']) ? $tfaSettings['enable_backup_method'] : 0;
		$backupMethodType = isset($tfaSettings['enable_backup_method_type']) ? $tfaSettings['enable_backup_method_type'] : '';
		$change2FAMethod = isset($tfaSettings['enable_change_2fa_method']) && $tfaSettings['enable_change_2fa_method'] == 1;
		$isChange2FAEnabled = $session->get('change2FAEnabled');

			$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
			$email = $currentUser->email;
			$username = $currentUser->username;

		if ((!is_array($row)) || (!isset($row['id'])) || ($row['id'] != $currentUser->id))
		{
			commonUtilitiesTfa::insertMoTfaUser($username, $currentUser->id, $email, $email, '');
		}

		if ($isChange2FAEnabled && $change2FAMethod)
		{
			if (isset($method) && !empty($method))
			{
				$info['stepThreeMethod'] = $post['miniorangetfa_method'];
				$session->set('motfa', $info);
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'backup_method', $backupMethodType);
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'active_method', $method);
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'three');
				commonUtilitiesTfa::delete_rba_settings_from_database($currentUser->id);

				if ($method == 'OOE')
				{
					if (!commonUtilitiesTfa::isValidUid($currentUser->id))
					{
						$session->set('steps', 'invalid');
					}
					else
					{
						$user = new miniOrangeUser;
						$response = json_decode($user->challenge($currentUser->id, 'OOE', true));

						if ($response->status == 'SUCCESS')
						{
								commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $response->txId);
								commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'three');
								$mo2faUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
								json_decode($user->mo2f_update_userinfo($mo2faUserDetails['email'], 'OOE'));
								$email = commonUtilitiesTfa::_getMaskedEmail($email);
								$session->set('steps', 'validateEmail');
								$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_OTP_SUCCESS_MSG') . $hiddenEmail . Text::_('COM_MINIORANGE_MSG_ENTER_OTP'));
								$session->set('mo_tfa_message_type', 'mo2f-message-status');
								$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

							return;
						}
					}
				}
				else
				{
					$session->set('mo_tfa_message', '');
					$session->set('steps', 'four');
					$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

					return;
				}
			}
		}
		else
		{
			$response = commonUtilitiesTfa::delete_user_from_server($currentUser->email);
			$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);

			$customerDetails = commonUtilitiesTfa::getCustomerDetails();
			$email = $currentUser->email;

			if ($customerDetails['email'] != $email)
			{
				$userCreateResponse = json_decode($user->mo_create_user($currentUser->id, $currentUser->name));

				if (strtolower($userCreateResponse->status) == 'error' && $userCreateResponse->message == 'An error occurred. Please contact miniOrange administrator.')
				{
					commonUtilitiesTfa::delete_user_from_joomla_database($email);
					$session->set('steps', 'three');
					$session->set('mo_tfa_message', $userCreateResponse->message);
					$session->set('mo_tfa_message_type', 'mo2f-message-error');
					$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

					return;
				}
			}

			$mo2faUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
			$userTfaMethodUpdateResponse = json_decode($user->mo2f_update_userinfo($mo2faUserDetails['email'], 'OOE'));

			if ($userTfaMethodUpdateResponse->status == 'SUCCESS')
			{
				if (isset($method) && !empty($method))
				{
					$info['stepThreeMethod'] = $post['miniorangetfa_method'];
					$session->set('motfa', $info);
					commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'backup_method', $backupMethodType);
					commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'active_method', $method);
					commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'three');

					if ($method == 'OOE')
					{
						if (!commonUtilitiesTfa::isValidUid($currentUser->id))
						{
							$session->set('steps', 'invalid');
						}
						else
						{
							$user = new miniOrangeUser;
							$response = json_decode($user->challenge($currentUser->id, 'OOE', true));

							if ($response->status == 'SUCCESS')
							{
								commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $response->txId);
								commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'three');
								$mo2faUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
								json_decode($user->mo2f_update_userinfo($mo2faUserDetails['email'], 'OOE'));
								$email = commonUtilitiesTfa::_getMaskedEmail($email);
								$result = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
								$emailNotify = !empty($result['mo_custom_email_success_message']) ? $result['mo_custom_email_success_message'] : Text::_('PLG_USER_CONSTANT_OTP_SENT_EMAIL');
								$msg = str_replace('##email##', $email, $emailNotify);
								$session->set('steps', 'validateEmail');
								$session->set('mo_tfa_message', $msg);
								$session->set('mo_tfa_message_type', 'mo2f-message-status');
								$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

								return;
							}
						}
					}
					else
					{
						$session->set('steps', 'four');
						$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

						return;
					}
				}
			}
			else
			{
				$session->set('steps', 'three');
				$session->set('mo_tfa_message', $userTfaMethodUpdateResponse->message);
				$session->set('mo_tfa_message_type', 'mo2f-message-error');
				$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

				return;
			}
		}

	}

	public function pageFourAndHAlf()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = isset($info['inline']['whoStarted']) ? $info['inline']['whoStarted'] : '';
		$currentUserId = commonUtilitiesTfa::getCurrentUserID($currentUser);
		$method = $info['stepThreeMethod'];
		$phone = $post['phone'];
		commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'phone', $phone);
		$tfaSettings = commonUtilitiesTfa::getMoTfaSettings();
		$enableBackupMethod = isset($tfaSettings['enable_backup_method']) ? $tfaSettings['enable_backup_method'] : 0;

		$moUser = new miniOrangeUser;

		$sendOtpResponse = json_decode($moUser->challenge($currentUserId, $method, true));

		if ($sendOtpResponse->status == 'SUCCESS')
		{
			$result = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
			$successMsg = !empty($result['mo_custom_phone_success_message']) ? $result['mo_custom_phone_success_message'] : Text::_('PLG_USER_CONSTANT_OTP_SENT_PHONE');
			$msg = str_replace('##phone##', $phone, $successMsg);
			commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'transactionId', $sendOtpResponse->txId);
			$session->set('mo_tfa_message', $msg);
			commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'transactionId', $sendOtpResponse->txId);
			$session->set('mo_tfa_message', $msg);
			$session->set('mo_tfa_message_type', 'mo2f-message-status');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
		else
		{
			$session->set('mo_tfa_message', $sendOtpResponse->message);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}

	}

	public function pageFourValidatePasscode()
	{

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = isset($info['inline']['whoStarted']) ? $info['inline']['whoStarted'] : '';
		$currentUserId = commonUtilitiesTfa::getCurrentUserID($currentUser);
		$method = $info['stepThreeMethod'];
		$email = $currentUser->email;

		$tfaSettings = commonUtilitiesTfa::getMoTfaSettings();
		$enableBackupMethod = isset($tfaSettings['enable_backup_method']) ? $tfaSettings['enable_backup_method'] : 0;
		$backupMethod = isset($tfaSettings['enable_backup_method_type']) ? $tfaSettings['enable_backup_method_type'] : "";

		if ($method == 'google' || $method == 'MA' || $method == 'AA' || $method == 'LPA' || $method == 'DUO')
		{
			$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUserId);
			$response = json_decode($user->validateGoogleToken($row['username'], $row['transactionId'], trim($post['Passcode']), $method));
		}
		elseif ($method == 'YK')
		{
			$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUserId);
			$response = $user->validateGoogleToken($row['username'], $row['transactionId'], $post['mo_auth_token_textfield'], $method);
			$response = json_decode($response);
		}
		else
		{
			$response = $user->validate($currentUserId, trim($post['Passcode']), $method, null, true);
			$response = json_decode($response);
		}

		if ($response->status == 'SUCCESS')
		{
			if ($enableBackupMethod == 1)
			{
				if ($method != 'google' && $method != 'MA' && $method != 'AA' && $method != 'LPA' && $method != 'DUO')
				{
					$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUserId);
					$user->mo2f_update_userinfo($row['email'], $method, '');
				}

				commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'status_of_motfa', 'five');
				commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'active_method', $method);
				commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'backup_method', $backupMethod);
				$session->set('mo_tfa_message', '');
				$session->set('steps', 'five');
				$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA&step=five');

				return;
			}
			else
			{
				if ($method != 'google' && $method != 'MA' && $method != 'AA' && $method != 'LPA' && $method != 'DUO')
				{
					$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUserId);
					$user->mo2f_update_userinfo($row['email'], $method, '');
				}

				commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'active_method', $method);
				commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'status_of_motfa', 'active');
				commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'backup_method', $backupMethod);
				$session->set('mo_tfa_message', '');
				$this->performLogin(true);
			}
		}
		else
		{
			$result = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
			$msg = !empty($result['mo_custom_invalid_otp_message']) ? $result['mo_custom_invalid_otp_message'] : Text::_('PLG_USER_CONSTANT_COMMON_MSG');
			$session->set('mo_tfa_message',  $msg);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
	}

	/*
	 * Legacy stepFiveSubmit implementation retained for reference.
	 */
	public function stepFiveSubmit()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$session = Factory::getSession();
		$question1 = trim($post['mo_tfa_ques_1']);
		$answer1 = trim(strtolower($post['mo_tfa_ans_1']));
		$question2 = trim($post['mo_tfa_ques_2']);
		$answer2 = trim(strtolower($post['mo_tfa_ans_2']));
		$question3 = trim($post['mo_tfa_ques_3']);
		$answer3 = trim(strtolower($post['mo_tfa_ans_3']));

		// Check for unique questions
		if ($question1 == $question2 || $question1 == $question3 || $question2 == $question3)
		{
			$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG_KBA'));
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}

		$user = new miniOrangeUser;
		$info = $session->get('motfa');
		$currentUser = isset($info['inline']['whoStarted']) ? $info['inline']['whoStarted'] : '';
		$currentUserId = commonUtilitiesTfa::getCurrentUserID($currentUser);

		$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUserId);

		$kbaResponse = json_decode($user->register_kba_details($row['email'], $question1, $answer1, $question2, $answer2, $question3, $answer3));

		if ($kbaResponse->status == 'SUCCESS')
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'status_of_motfa', 'active');
			$this->performLogin(true);
		}
		else
		{
			$session->set('mo_tfa_message', $kbaResponse->message);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
	}


	public function stepFiveSubmitForBackupCode()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = isset($info['inline']['whoStarted']) ? $info['inline']['whoStarted'] : '';
		$currentUserId = commonUtilitiesTfa::getCurrentUserID($currentUser);
		$backupCodes = isset($post['backup_codes_values']) ? $post['backup_codes_values'] : '';
		$encodedBackupCodes = base64_encode($backupCodes);
		$tfaSettings   = commonUtilitiesTfa::getTfaSettings();
		$backupMethodType = isset($tfaSettings['enable_backup_method_type']) ? $tfaSettings['enable_backup_method_type'] : '';
		commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'mo_backup_codes', $encodedBackupCodes);
		commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'status_of_motfa', 'active');
		commonUtilitiesTfa::updateOptionOfUser($currentUserId, 'backup_method', $backupMethodType);
		$this->performLogin(true);

	}

	public function handleBackOfInline()
	{
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = isset($info['inline']['whoStarted']) ? $info['inline']['whoStarted'] : '';
		$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);

		if (!empty($row))
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', '');
		}

		if ($session->get('started_at_admin') == 'yes')
		{
			$this->setRedirect(Uri::base() . 'administrator/index.php');
		}
		else
		{
			$this->setRedirect('index.php');
		}

		return;
	}

	public function backValidateBackup()
	{
		$session = Factory::getSession();
		$session->set('steps', 'active');
		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function gotoPreviousStep()
	{
		$session = Factory::getSession();
		$session->set('steps', 'three');
		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function navigateToBack()
	{
		$session = Factory::getSession();
		$session->set('steps', 'invokeOOE');
		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function handleBackOfInlineTwo()
	{
		$session = Factory::getSession();
		$session->set('steps', 'one');
		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function handleBackOfInlineThree()
	{
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = $info['inline']['whoStarted'];
		commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'one');
		$session->set('steps', 'one');
		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function handleBackOnChange2FA()
	{
		$session = Factory::getSession();
		$session->set('steps', 'active');
		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function handleBackOfInlineFour()
	{
		$session = Factory::getSession();
		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$session->set('steps', 'three');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function handleBackOfInlineFive()
	{
		$session = Factory::getSession();
		$tfaSettings = commonUtilitiesTfa::getMoTfaSettings();
		$isChange2FAEnabled = $session->get('change2FAEnabled');
		$change2FAMethod = isset($tfaSettings['enable_change_2fa_method']) && $tfaSettings['enable_change_2fa_method'] == 1;

		if ($isChange2FAEnabled && $change2FAMethod)
		{
			$session->set('steps', 'invokeOOE');
		}
		else
		{
			$session->set('steps', 'four');
		}

		$session->set('mo_tfa_message', '');
		$session->set('mo_tfa_message_type', '');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	private function isMoTfaSuccessResponse($response)
	{
		if (!is_object($response) || !isset($response->status))
		{
			return false;
		}

		return strcasecmp(trim((string) $response->status), 'SUCCESS') === 0;
	}

	private function completeTfaLoginAfterValidation()
	{
		$session = Factory::getSession();
		$session->clear('mo_tfa_message');
		$session->clear('mo_tfa_message_type');
		$this->performLogin();
	}

	public function validateTfaChallange()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$userId = $session->get('current_user_id');

		if (empty($userId))
		{
			$userId = $session->get('juserId');
		}

		$challengeResponse = $session->get('challenge_response');

		if (empty($userId) || empty($challengeResponse) || empty($challengeResponse->authType))
		{
			$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG_INVALID_KBA_CHALLENGE'));
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}

		$response = json_decode($user->validate($userId, $post['passcode'], $challengeResponse->authType, null));
		$attributes = "";

		$reconfigure2FA = isset($post['reconfigure_2fa']) ? $post['reconfigure_2fa'] : '';
		$rememberDevice = isset($post['remember_device']) ? $post['remember_device'] : '';

		if (isset($post['miniorange_rba_attributes']))
		{
			$attributes = $post['miniorange_rba_attributes'];
		}

		if (!$this->isMoTfaSuccessResponse($response))
		{
			if (is_object($response) && !empty($response->txId))
			{
				commonUtilitiesTfa::updateOptionOfUser($userId, 'transactionId', $response->txId);
			}

			$this->showInvalidMessage($response);

			return;
		}

		if ($reconfigure2FA == 'on')
		{
			$session->set('steps', 'three');
			$moTfa = array('inline' => array('whoStarted' => Factory::getUser($userId), 'status' => 'attempted'));
			$session->set('motfa', $moTfa);
			$session->set('mo_tfa_message', '');
			$session->set('change2FAEnabled', 'TRUE');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}

		if ($rememberDevice == 'on')
		{
			$db = MoTfaDb::getDb();
			$query = $db->getQuery(true);

			$columns = array('user_id', 'mo_rba_device');

			$values = array($db->quote($userId), $db->quote($attributes));
			$query
				->insert($db->quoteName('#__miniorange_rba_device'))
				->columns($db->quoteName($columns))
				->values(implode(',', $values));

			$db->setQuery($query);
			$db->execute();
			$cookieValue = self::getRandomString(8);
			$cookieName = "rba";
			commonUtilitiesTfa::setMoCookie($cookieName, $cookieValue, time() + 86400, "/");
		}

		$this->completeTfaLoginAfterValidation();
	}

	private function getRandomString($n)
	{
		$characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$randomString = '';
		$maxIndex = strlen($characters) - 1;

		for ($i = 0; $i < $n; $i++)
		{
			$randomString .= $characters[random_int(0, $maxIndex)];
		}

		return $randomString;
	}

	public function showInvalidMessage($response)
	{
		if ($this->isMoTfaSuccessResponse($response))
		{
			$this->completeTfaLoginAfterValidation();

			return;
		}

		$session = Factory::getSession();
		$message = (is_object($response) && isset($response->message)) ? $response->message : Text::_('PLG_USER_CONSTANT_COMMON_MSG');
		$session->set('mo_tfa_message', $message);
		$session->set('mo_tfa_message_type', 'mo2f-message-error');
		$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

		return;
	}

	public function handleForgotForm()
	{
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$userId = $session->get('current_user_id');
		$getUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($userId);

		if ($getUserDetails['backup_method'] == 'backupCodes')
		{
			$session->set('steps', 'backup');
			$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG'));
			$session->set('mo_tfa_message_type', 'mo2f-message-status');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
		elseif ($getUserDetails['backup_method'] == 'securityQuestion')
		{
			$response = json_decode($user->challenge($userId, 'KBA'));

			if ($response->status == 'SUCCESS')
			{
				$session->set('kba_response', $response);
				commonUtilitiesTfa::updateOptionOfUser($userId, 'transactionId', $response->txId);
				$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG_KBA1'));
				$session->set('mo_tfa_message_type', 'mo2f-message-status');
				$session->set('steps', 'KBA');
				$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

				return;
			}
			else
			{
				$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG_KBA2'));
				$session->set('mo_tfa_message_type', 'mo2f-message-error');
				$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

				return;
			}
		}

	}

	public function validateBackupCodes()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];

		$session = Factory::getSession();
		$currentUserid = $session->get('current_userid');
		$enteredBackupCodeValue = trim(isset($post['backup_code_value']) ? $post['backup_code_value'] : '');
		$getUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($currentUserid);
		$storedBackupCodes = isset($getUserDetails['mo_backup_codes']) ? $getUserDetails['mo_backup_codes'] : '';
		$storedBackupCodes = base64_decode($storedBackupCodes);
		$storedBackupCodes = explode(',', $storedBackupCodes);

		if (in_array($enteredBackupCodeValue, $storedBackupCodes))
		{
			foreach (array_keys($storedBackupCodes, $enteredBackupCodeValue) as $key)
			{
				unset($storedBackupCodes[$key]);
			}

			$storedBackupCodes = implode(',', $storedBackupCodes);
			$alteredBackupCodes = base64_encode($storedBackupCodes);
			commonUtilitiesTfa::updateOptionOfUser($currentUserid, 'mo_backup_codes', $alteredBackupCodes);
			self::performLogin();
		}
		else
		{
			$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG_INVALID_CODE'));
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect(Uri::root() . 'index.php?option=com_miniorange_twofa&view=miniorange_twoFA&taskbcode=generatebackupcode');
		}

	}

	public function SubmitKBAForm()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$userId = $session->get('current_user_id');
		$challengeInfo = $session->get('kba_response');

		if (empty($challengeInfo) || empty($challengeInfo->questions))
		{
			$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG_INVALID_KBA_CHALLENGE'));
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}

		$questions = $challengeInfo->questions;
		$answers = array();

		foreach ($questions as $key => $value)
		{
			$answerKey = 'answer' . $key;

			if (isset($post[$answerKey]))
			{
				$tempArr = array(
					"question" => trim($value->question),
					"answer" => trim(strtolower($post[$answerKey])),
				);
				array_push($answers, $tempArr);
			}
			else
			{
				$session->set('mo_tfa_message', Text::_('COM_MINIORANGE_MSG_MISSING_ANSWERS'));
				$session->set('mo_tfa_message_type', 'mo2f-message-error');
				$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

				return;
			}
		}

		$response = json_decode($user->validate($userId, null, 'KBA', $answers));

		if ($response->status == 'SUCCESS')
		{
			$this->performLogin();
		}
		else
		{
			$session->set('mo_tfa_message', $response->message);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
	}


	public function performLogin($inline = false)
	{
		$session = Factory::getSession();

		// Check if this is a registration flow TFA setup
		$flowType = $session->get('flow_type');
		$tfaRegistrationInProgress = $session->get('tfa_registration_in_progress');

		if ($flowType === 'registration' && $tfaRegistrationInProgress === true)
		{
			// Clear registration-related session variables
			$session->clear('flow_type');
			$session->clear('tfa_registration_in_progress');
			$session->clear('motfa');
			$session->clear('steps');
			$session->clear('mo_tfa_message');
			$session->clear('mo_tfa_message_type');
			$session->clear('current_user_id');
			$session->clear('current_userid');
			$session->clear('tfa_verified');

			// Redirect to normal Joomla registration completion page
			$this->setRedirect('index.php/component/users/registration?Itemid=101', Text::_('COM_MINIORANGE_MSG_TFA_SETUP_COMPLETE'));

			return;
		}

		if ($inline)
		{
			$info = $session->get('motfa');
			$userId = isset($info['inline']['whoStarted']->id) && !empty($info['inline']['whoStarted']->id) ? $info['inline']['whoStarted']->id : '';

			if (empty($userId) || $userId == '')
			{
				$userId = $session->get('juserId');
			}
		}
		else
		{
			$userId = $session->get('current_user_id');

			if (empty($userId))
			{
				$userId = $session->get('juserId');
			}
		}

		if (empty($userId))
		{
			$this->setRedirect('index.php?option=com_users&view=login');

			return;
		}

		$currentUser = Factory::getUser($userId);
		$session->set('tfa_verified', 'yes');

		$app = Factory::getApplication();
		$isroot = $currentUser->authorise('core.login.admin');

		$isChange2FAEnabled = $session->get('change2FAEnabled');

		if ($isroot && $session->get('started_at_admin') == 'yes')
		{
			$session->clear('tfa_verified');
			$session->clear('steps');
			$session->clear('motfa');
			$session->clear('current_user_id');
			$session->clear('challenge_response');
			$session->clear('mo_tfa_message');
			$session->clear('mo_tfa_message_type');
			$session->clear('kba_response');
			$salt = bin2hex(random_bytes(random_int(10, 50)));
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $salt);
			$this->setRedirect(Uri::base() . 'administrator/index.php?tfa_login=' . $userId . '&user=' . $salt);

			return;
		}
		else
		{
			PluginHelper::importPlugin('user');
			$options = array();
			$options['action'] = 'core.login.site';
			$response = new stdClass;
			$response->username = $currentUser->username;
			$response->language = '';
			$response->email = $currentUser->email;
			// phpcs:disable Joomla.NamingConventions.ValidVariableName
			$response->password_clear = '';
			// phpcs:enable Joomla.NamingConventions.ValidVariableName
			$response->fullname = '';
			$result = $app->triggerEvent('onUserLogin', array((array) $response, $options));

			if ($isChange2FAEnabled)
			{
				$this->setRedirect('index.php', "TFA reset successful");
			}
			elseif (in_array(false, $result))
			{
				$app->logout($currentUser->id);
				$this->setRedirect('index.php');

				return;
			}

			$isIdpInstalled = commonUtilitiesTfa::isIdPInstalled();

			if (isset($isIdpInstalled['enabled']) && $isIdpInstalled['enabled'] == 1)
			{
				commonUtilitiesTfa::setMoCookie('2faInvokedSuccessfully', '1', time() + 3600, '/');
				$samlRequest = isset($_COOKIE['SAMLRequest']) ? $_COOKIE['SAMLRequest'] : '';

				if (!empty($samlRequest))
				{
					$this->setRedirect($samlRequest);
					commonUtilitiesTfa::setMoCookie('SAMLRequest', '', time() - 3600, '/');

					return;
				}
			}

			$redirectUrl = commonUtilitiesTfa::getTfaSettings()['afterLoginRedirectUrl'];
			$redirectUrl = empty($redirectUrl) ? 'index.php' : $redirectUrl;
			$this->setRedirect($redirectUrl, Text::_('COM_MINIORANGE_MSG_SUCCESS'));

			return;
		}
	}

	public function validateEmail()
	{

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$email = $post['miniorange_registered_email'];
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$session->set('ooe_for_change_2fa', 'TRUE');
		$currentUser = $info['inline']['whoStarted'];

		$row = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);

		if (is_array($row) && isset($row['id']) && $row['id'] == $currentUser->id)
		{
			commonUtilitiesTfa::updateMoTfaUser($currentUser->id, $email, $email, '');
		}
		else
		{
			commonUtilitiesTfa::insertMoTfaUser($currentUser->$username, $currentUser->id, $email, $email, '');
		}

		$user = new miniOrangeUser;

		$response = json_decode($user->challenge($currentUser->id, 'OOE', true));

		if ($response->status == 'SUCCESS')
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $response->txId);
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'one');
			$mo2faUserDetails = commonUtilitiesTfa::getMoTfaUserDetails($currentUser->id);
			json_decode($user->mo2f_update_userinfo($mo2faUserDetails['email'], 'OOE'));
			$session->set('steps', 'validateEmail');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
		else
		{
			$session->set('mo_tfa_message', $response->message);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
	}

	public function validateOOE()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$session = Factory::getSession();
		$info = $session->get('motfa');
		$currentUser = $info['inline']['whoStarted'];
		$tfaSettings = commonUtilitiesTfa::getTfaSettings();
		$backupMethodType = isset($tfaSettings['enable_backup_method_type']) ? $tfaSettings['enable_backup_method_type'] : '';
		$enableBackupMethod = isset($tfaSettings['enable_backup_method']) ? $tfaSettings['enable_backup_method'] : 0;
		$response = $user->validate($currentUser->id, $post['Passcode'], null, null, true);
		$response = json_decode($response);

		if ($response->status == 'SUCCESS')
		{
			if ($enableBackupMethod == 1)
			{
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'five');
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'backup_method', $backupMethodType);
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'active_method', 'OOE');
				$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');
				$session->set('steps', 'five');

				return;
			}
			else
			{
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'active_method', 'OOE');
				commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'status_of_motfa', 'active');
				$this->performLogin(true);

				return;
			}
		}
		else
		{
			$result = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
			$msg = !empty($result['mo_custom_invalid_otp_message']) ? $result['mo_custom_invalid_otp_message'] : Text::_('PLG_USER_CONSTANT_COMMON_MSG');
			$session->set('mo_tfa_message', $msg);
			$session->set('mo_tfa_message_type', 'mo2f-message-error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=miniorange_twoFA');

			return;
		}
	}

	// phpcs:enable Joomla.NamingConventions.ValidFunctionName
}

