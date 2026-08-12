<?php
/**
 * @package     Joomla.User
 * @subpackage  plg_user_miniorangetfa
 * @author      miniOrange Security Software Pvt. Ltd.
 * @copyright   Copyright (C) 2015 miniOrange (https://www.miniorange.com)
 * @license     GNU General Public License version 3; see LICENSE.txt
 * @contact     info@xecurify.com
 */

defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\CMS\String\PunycodeHelper;

include_once JPATH_SITE . DIRECTORY_SEPARATOR . 'administrator' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'DbHelper.php';
require_once 'miniorangetfa.php';
jimport('miniorangetfa.utility.commonUtilitiesTfa');

/*
	Add_action( 'init', 'Miniorange_Customer_Validation_Handle_form' , 1 );
	Add_action( 'mo_validate_otp', 'handleValidationFormAction' , 1, 2);
	Add_filter('mo_filter_phone_before_api_call','_filter_phone_before_api_call',1,1);
	*/

/**
 * This function is called from every form handler class to start the OTP
 * Verification process. Keeps certain variables in session and start the
 * OTP Verification process.
 *
 * @param   string       $userLogin     Username submitted by the user
 * @param   string       $userEmail     Email submitted by the user
 * @param   mixed        $errors        Error variable (currently not being used)
 * @param   string       $otpType       Email or sms verification
 * @param   string|null  $phoneNumber   Phone number submitted by the user
 * @param   string       $password      Password submitted by the user
 * @param   array|null   $extraData     Extra data submitted by the user
 * @param   bool         $fromBoth      Denotes if user has a choice between email and phone verification
 * @param   int          $resend        Resend flag
 */
function Miniorange_Site_Challenge_otp($userLogin, $userEmail, $errors, $otpType, $phoneNumber = null, $password = "", $extraData = null, $fromBoth = false, $resend = 0)
{
	$session = Factory::getSession();
	$session->set('user_email', $userEmail);
	$session->set('user_login', $userLogin);
	$session->set('user_password', $password);
	$session->set('phone_number_mo', $phoneNumber);
	$session->set('extra_data', $extraData);
	handleOtpAction($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $extraData, $resend);
}

/**
 * Route OTP action to the appropriate logic handler.
 */
function handleOtpAction($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $extraData, $resend = 0)
{
	$session = Factory::getSession();

	switch ($otpType)
	{
		case 'phone':
			$GLOBALS['phoneLogic']->handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend);
			break;

		case 'email':
			$GLOBALS['emailLogic']->handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend);
			break;

		case 'otp_over_email_or_sms':
			$GLOBALS['emailOrPhoneLogic']->handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend);
			break;

		case 'otp_over_email_and_sms':
			if (isset($_COOKIE['email_verified']) && $_COOKIE['email_verified'] == $userEmail)
			{
				$GLOBALS['phoneLogic']->handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend);
			}
			else
			{
				$GLOBALS['emailLogic']->handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend);
			}
			break;

		case 'both':
			miniorangeVerificationUserChoice($userLogin, $userEmail, $phoneNumber, MoMessages::showMessage('CHOOSE_METHOD'), $otpType);
			break;
	}
}

/**
 * Handle form validation requests from the OTP verification flow.
 */
function Miniorange_Customer_Validation_Handle_form()
{
	if (array_key_exists('option1', $_REQUEST))
	{
		switch (trim($_REQUEST['option1']))
		{
			case "validation_goBack":
				handleValidationGoBackAction();
				break;

			case "miniorange-validate-otp-form":
				handleValidationFormAction();
				break;

			case "verification_resend_otp_phone":
				handleVerificationResendOtpAction("phone");
				break;

			case "verification_resend_otp_email":
				$fromBoth = Factory::getApplication()->input->get->post(['from_both']) == 'true' ? true : false;
				handleVerificationResendOtpAction("email", $fromBoth);
				break;

			case "verification_resend_otp_both":
				$fromBoth = Factory::getApplication()->input->get->post(['from_both']) == 'true' ? true : false;
				handleVerificationResendOtpAction("both", $fromBoth);
				break;

			case "miniorange-validate-otp-choice-form":
				handleValidateOtpChoiceForm(Factory::getApplication()->input->get->post);
				break;

			case "check_mo_ln":
				MoUtility::handleMoCheckLn(
					true,
					"mo_customer_validation_admin_customer_key",
					"mo_customer_validation_admin_api_key"
				);
				break;
		}
	}
}

/**
 * Validate submitted OTP token.
 */
function handleValidationFormAction($requestVariable = 'mo_customer_validation_otp_token', $otpToken = null)
{
	MoUtility::checkSession();
	$session = Factory::getSession();
	$app     = Factory::getApplication();
	$input   = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
	$post    = ($input && $input->post) ? $input->post->getArray() : [];
	$customerDetails = commonUtilitiesTfa::getCustomerDetails();
	$otpMethod       = isset($customerDetails['registration_otp_type']) ? $customerDetails['registration_otp_type'] : 0;

	if ($otpMethod == 1)
	{
		$otpMethodSub = 'Email';
	}
	elseif ($otpMethod == 2)
	{
		$otpMethodSub = 'SMS';
	}
	elseif ($otpMethod == 3)
	{
		$otpMethodSub = 'Email or SMS';
	}
	else
	{
		$otpMethodSub = 'Email and SMS';
	}

	$userLogin     = $session->get('user_login');
	$userEmail     = $session->get('user_email');
	$phoneNumberMo = $session->get('phone_number_mo');
	$userPassword  = $session->get('user_password');
	$extraData     = $session->get('extra_data');
	$userLogin     = !MoUtility::isBlank($userLogin) ? $userLogin : null;
	$userEmail     = !MoUtility::isBlank($userEmail) ? $userEmail : null;
	$phoneNumber   = !MoUtility::isBlank($phoneNumberMo) ? $phoneNumberMo : null;
	$password      = !MoUtility::isBlank($userPassword) ? $userPassword : null;
	$extraData     = !MoUtility::isBlank($extraData) ? $extraData : null;
	$session       = Factory::getSession();
	$txID          = $session->get('test');
	$otpToken      = !is_null($requestVariable) && array_key_exists($requestVariable, $_REQUEST)
		&& !MoUtility::isBlank($_REQUEST[$requestVariable]) ? $_REQUEST[$requestVariable] : $otpToken;

	if (!is_null($otpToken))
	{
		$response = MocURLOTP::validateOtpToken($txID, $otpToken);
		$content  = json_decode($response, true);

		if (is_array($content) && isset($content['status']))
		{
			switch ($content['status'])
			{
				case 'SUCCESS':
					$currentTime = time();

					if ($otpMethod != 4)
					{
						commonUtilitiesTfa::add_otp_transaction($otpMethodSub, $userEmail, $phoneNumber, 'Yes', 'Yes', $currentTime);
					}
					else
					{
						if ($session->get('inPhone') == 'yes')
						{
							commonUtilitiesTfa::add_otp_transaction($otpMethodSub, $userEmail, $phoneNumber, 'Yes', 'Yes', $currentTime);
						}
					}

					handleSuccessValidated($userLogin, $userEmail, $password, $phoneNumber, $extraData);
					$session->set('email_verification_in_step1', "yes");

					if ($session->get('otp_type') == "otp_over_email_and_sms")
					{
						if ($session->get('inPhone') != 'yes')
						{
							$session->set('inPhoneVerification', 'yes');
							commonUtilitiesTfa::setMoCookie('email_verified', $userEmail);
							$GLOBALS['phoneLogic']->handleLogic($userLogin, $userEmail, $phoneNumber, 'otp_over_email_and_sms', false, 0);
						}
					}

					$userExist = UserHelper::getUserId($userLogin);
					break;

				default:
					$currentTime = time();
					commonUtilitiesTfa::add_otp_transaction($otpMethodSub, $userEmail, $phoneNumber, 'Yes', 'No', $currentTime);
					handleErrorValidated($userLogin, $userEmail, $phoneNumber);
					break;
			}
		}
	}
}

/**
 * Handle successful OTP validation.
 */
function handleSuccessValidated($userLogin, $userEmail, $password, $phoneNumber, $extraData)
{
	if (isset($phoneNumber))
	{
		$userId = UserHelper::getUserId($userLogin);

		$app   = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];

		if (isset($post['__cf_token']))
		{
			$username = $post['username'];
			$name     = isset($post['name']) ? $post['name'] : $username;
			$password = $post['password'];
			$email    = $post['email'];
			$phone    = $post['phone'];

			addUserToJoomla($username, $name, $email, $password, '2', true);
		}

		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);
		$fields = array(
			$db->quoteName('profile_value') . ' = ' . $db->quote($phoneNumber),
			$db->quoteName('ordering') . ' = 2'
		);
		$conditions = array(
			$db->quoteName('user_id') . ' = ' . $db->quote($userId),
			$db->quoteName('profile_key') . ' = ' . $db->quote('profile.phone')
		);
		$query->update($db->quoteName('#__user_profiles'))->set($fields)->where($conditions);
		$db->setQuery($query);
		$db->execute();
	}

	MoUtility::checkSession();
	$session = Factory::getSession();
	$session->set('formvalidation', 'success');
	$session->set('test-refresh', null);
	$session->set('phone-test-refresh', null);
	$session->set('both-refresh', null);

	if ($session->get('otp_method') == 'email' || $session->get('otp_method') == 'phone' || $session->get('otp_method') == 'otp_over_email_or_sms')
	{
		$session->set('reset-refresh', null);
	}

	if ($session->get('otp_type') == 'otp_over_email_and_sms' && $session->get('inEmail') == 'yes')
	{
		$session->set('reset-refresh', null);
		$session->set('inEmail', null);
	}

	if ($session->get('otp_type') == 'otp_over_email_and_sms' && ($session->get('inPhoneVerification') == 'yes' || $session->get('inPhone') == 'yes'))
	{
		$session->set('reset-refresh', null);
		$session->set('inPhoneVerification', null);
		$session->set('otp_type', null);
		commonUtilitiesTfa::setMoCookie('email_verified', '', time() - 3600);
	}

	$session->set('inPhone', null);
	$session->set('transaction_id_email', null);
}

/**
 * Add a user to Joomla.
 */
function addUserToJoomla($username, $name, $email, $password, $groups, $activate = false)
{
	jimport('joomla.user.helper');

	$groups = is_string($groups) ? explode(',', $groups) : (array) $groups;

	$data = [
		'name'     => $name,
		'username' => $username,
		'password' => $password,
		'email'    => PunycodeHelper::emailToPunycode($email),
		'groups'   => $groups
	];

	if (!$activate)
	{
		$hash = JApplicationHelper::getHash(UserHelper::genRandomPassword());
		$data['activation'] = $hash;
		$data['block'] = 1;
	}

	PluginHelper::importPlugin('user');
	$user = new User;

	if (!$user->bind($data))
	{
		throw new Exception($user->getError());
	}

	if (!$user->save())
	{
		throw new Exception($user->getError());
	}

	return $user;
}

/**
 * Handle failed OTP validation.
 */
function handleErrorValidated($userLogin, $userEmail, $phoneNumber)
{
	MoUtility::checkSession();
	$customerDetails = commonUtilitiesTfa::getCustomerDetails();
	$otpVerType      = isset($customerDetails['login_otp_type']) ? $customerDetails['login_otp_type'] : '';
	$fromBoth        = strcasecmp($otpVerType, "both") == 0 ? true : false;
	miniorangeSiteOtpValidationForm($userLogin, $userEmail, $phoneNumber, MoUtility::getInvalidOtpMethod(), $otpVerType, $fromBoth);
}

/**
 * Handle redirect when user clicks go back on the OTP Verification pop up.
 */
function handleValidationGoBackAction()
{
	MoUtility::checkSession();
	$session = Factory::getSession();
	$currentUrl = $session->get('current_url');
	$app   = Factory::getApplication();
	$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
	$post  = ($input && $input->post) ? $input->post->getArray() : [];
	$customerDetails = commonUtilitiesTfa::getCustomerDetails();
	$otpType         = isset($customerDetails['registration_otp_type']) ? $customerDetails['registration_otp_type'] : 0;
	$userEmail       = isset($post['email']) ? $post['email'] : '';
	$userPhoneNumber = isset($post['phone']) ? $post['phone'] : '';
	$currentTime     = time();

	if ($otpType == 1)
	{
		$method = "Email";
	}
	elseif ($otpType == 2)
	{
		$method = "SMS";
	}
	elseif ($otpType == 3)
	{
		$method = "Email or SMS";
	}
	else
	{
		$method = "Email and SMS";
	}

	if ($session->get('otp_status') == 'SUCCESS')
	{
		commonUtilitiesTfa::add_otp_transaction($method, $session->get('user_email'), $session->get('phone_number_mo'), 'Yes', 'No', $currentTime);
	}
	elseif ($session->get('otp_status') == 'FAILED')
	{
		commonUtilitiesTfa::add_otp_transaction($method, $session->get('user_email'), $session->get('phone_number_mo'), 'No', 'No', $currentTime);
	}

	$url = isset($currentUrl) ? $currentUrl : '';
	echo $url;
	PlgUserMiniorangetfa::unsetOTPSessionVariables();
	$session->set('test-refresh', null);
	$session->set('phone-test-refresh', null);
	$session->set('both-refresh', null);
	$session->set('reset-refresh', null);
	$session->set('transaction_id_email', null);
	$session->set('otp_type', null);
	$session->set('inPhone', null);
	$session->set('inPhoneVerification', null);
	$session->set('otp_status', null);

	header("location:" . $url);
}

/**
 * Handle the resend OTP Verification process.
 *
 * @param   string  $otpType   Email or sms verification
 * @param   bool    $fromBoth  Denotes if user has a choice between email and phone verification
 */
function handleVerificationResendOtpAction($otpType, $fromBoth = false)
{
	MoUtility::checkSession();
	$session     = Factory::getSession();
	$userEmail   = $session->get('user_email');
	$userLogin   = $session->get('user_login');
	$password    = $session->get('user_password');
	$phoneNumber = $session->get('phone_number_mo');
	$extraData   = $session->get('extra_data');
	handleOtpAction($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $extraData);
}

/**
 * Start the OTP verification process based on user input.
 *
 * @param   array  $postdata  The data posted
 */
function handleValidateOtpChoiceForm($postdata)
{
	MoUtility::checkSession();
	$session       = Factory::getSession();
	$userLogin     = $session->get('user_login');
	$userEmail     = $session->get('user_email');
	$phoneNumberMo = $session->get('phone_number_mo');
	$userPassword  = $session->get('user_password');
	$extraData     = $session->get('extra_data');

	if (strcasecmp($postdata['mo_customer_validation_otp_choice'], 'user_email_verification') == 0)
	{
		Miniorange_Site_Challenge_otp($userLogin, $userEmail, null, "email", $phoneNumberMo, $userPassword, $extraData, true);
	}
	else
	{
		Miniorange_Site_Challenge_otp($userLogin, $userEmail, null, "phone", $phoneNumberMo, $userPassword, $extraData, true);
	}
}
