<?php

/**
 * @package     Joomla.Component
 * @subpackage  com_miniorange_twofa
 * @author      miniOrange Security Software Pvt. Ltd.
 * @copyright   Copyright (C) 2015 miniOrange (https://www.miniorange.com)
 * @license     GNU General Public License version 3; see LICENSE.txt
 * @contact     info@xecurify.com
 */
defined('_JEXEC') or die('Restricted access');

// Import common utilities from library
jimport('miniorangetfa.utility.commonUtilitiesTfa');
jimport('miniorangetfa.utility.miniOrangeUser');

use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\UserHelper;
use Joomla\CMS\Factory;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
include_once JPATH_SITE . DIRECTORY_SEPARATOR . 'administrator' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'DbHelper.php';

class Miniorange_TwofaControllersetup_Two_Factor extends FormController
{
	// phpcs:disable Joomla.NamingConventions.ValidFunctionName

	/**
	 * Configure two factor test step one.
	 *
	 * @return  void
	 */
	public function configure()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$currentUser = Factory::getUser();
		$username = '';
		$email    = '';
		$phone    = '';

		$authType = $post['authType'];

		if (isset($post['authType']) && $post['authType'] == 'OOSE')
		{
			$username = isset($post['Email']) ? $post['Email'] : '';
			$email    = isset($post['Email']) ? $post['Email'] : '';
			$phone    = $post['Phone'];
		}
		elseif (isset($post['authType']) && $post['authType'] == 'OOS')
		{
			$authType = 'OOS';
			$username = $currentUser->email;
			$phone    = $post['Phone'];
			$email    = "";
		}
		else
		{
			$authType = 'OOE';
			$username = isset($post['Email']) ? $post['Email'] : '';
			$email    = isset($post['Email']) ? $post['Email'] : '';
			$phone    = "";
		}

		$user     = new miniOrangeUser;
		$response = json_decode($user->challengeTest($authType, true, $email, $phone));
		commonUtilitiesTfa::setMoCookie('step_two_txID', $response->txId);

		if ($response->status == 'SUCCESS')
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&configure=' . $authType . '&step=2', Text::_('COM_MINIORANGE_SETUP2FA_OTP_MSG'));

			return;
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&configure=' . $authType, $response->message, 'error');

			return;
		}
	}

	public function configure_step_two()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$user = new miniOrangeUser;
		$currentUser = Factory::getUser();
		$secret = Factory::getApplication()->input->cookie->get('step_two_txID');
		commonUtilitiesTfa::setMoCookie('step_two_txID', '', time() - 3600);
		$response = $user->validateTest($post['Otp_token'], $post['configuring'], null, true, $secret);
		$response = json_decode($response);

		if ($response->status == 'SUCCESS')
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', Text::_('COM_MINIORANGE_SETUP2FA_TESTED'), 'success');

			return;
		}
		else
		{
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&configure=' . $post['configuring'] . '&step=2',
				$response->message,
				'error'
			);

			return;
		}
	}

	public function validateAppPasscode()
	{
		$cTime = date("Y-m-d", time());
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$get = ($input && $input->get) ? $input->get->getArray() : [];

		$name = $get['AppName'];
		$appName = array(
			"google" => "Google",
			"AA" => "Authy",
			"MA" => "Microsoft",
			"LPA" => "LastPass",
			"DUO" => "DUO",
		);
		$passcode = $post['google_passcode'];
		$user = new miniOrangeUser;

		$details = commonUtilitiesTfa::getCustomerDetails();
		$response = json_decode($user->validateGoogleToken($details['email'], $post['txID'], $passcode, $get['AppName']));

		if ($response->status == 'SUCCESS')
		{
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor',
				Text::_('COM_MINIORANGE_SETUP2FA_TESTED') . $appName[$name] . Text::_(' COM_MINIORANGE_SETUP2FA_AUTH_METHOD')
			);

			return;
		}
		elseif ($response->status == 'FAILED')
		{
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&configure=' . $get['AppName'] . '&step=3',
				Text::_('COM_MINIORANGE_SETUP2FA_INVALID'),
				'error'
			);

			return;
		}
	}
	public function support()
	{
		$cTime = date("Y-m-d", time());
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$phone = isset($post['phone']) ? $post['phone'] : '';

		if (isset($post['mo_support_country_code']) && isset($post['mo_support_query_phone']))
		{
			$phone = $post['mo_support_country_code'] . preg_replace('/\D/', '', $post['mo_support_query_phone']);
		}

		$obj = new Mo_Tfa_Customer;
		$response = $obj->submitContactUs($post['email'], $phone, $post['query']);

		if ($response != 'Query submitted.')
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG'), 'error');

			return;
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG1'));

			return;
		}
	}

	public function trialsupport()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$cTime = date("Y-m-d", time());
		$obj = new Mo_Tfa_Customer;
		$response = $obj->submitTrialRequest(
			$post['trial_or_demo'],
			$post['trial_email_id'],
			$post['trial_mobile_number'],
			$post['trial_plan'],
			$post['trial_description']
		);

		if (json_last_error() == JSON_ERROR_NONE)
		{
			if (is_array($response) && array_key_exists('status', $response) && $response['status'] == 'ERROR')
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', $response['message'], 'error');

				return;
			}
			else
			{
				if ($response == false)
				{
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG'), 'error');

					return;
				}
				else
				{
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG1'));

					return;
				}
			}
		}

		$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG2'), 'error');

		return;
	}

	public function callSupport()
	{
		$cTime = date("Y-m-d", time());
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];

		if (count($post) == 0)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_FILL_DETAILS'), 'error');

			return;
		}

		$queryEmail = $post['mo_sp_setup_call_email'];
		$query = $post['mo_sp_setup_call_issue'];
		$description = $post['mo_sp_setup_call_desc'];
		$callDate = $post['mo_sp_setup_call_date'];
		$timeZone = $post['mo_sp_setup_call_timezone'];

		if (empty($queryEmail) || empty($query) || empty($description) || empty($callDate) || empty($timeZone))
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_FIELDS_MANDATORY'), 'error');

			return;
		}
		else
		{
			$contact = new Mo_Tfa_Customer;
			$submitted = json_decode($contact->requestSetupCall($queryEmail, $query, $description, $callDate, $timeZone), true);

			if (json_last_error() == JSON_ERROR_NONE)
			{
				if (is_array($submitted) && array_key_exists('status', $submitted) && $submitted['status'] == 'ERROR')
				{
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', $submitted['message'], 'error');

					return;
				}
				else
				{
					if ($submitted == false)
					{
						$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG'), 'error');

						return;
					}
					else
					{
						$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG1'));

						return;
					}
				}
			}

			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG2'), 'error');

			return;
		}
	}

	public function requestQuote()
	{
		$cTime = date("Y-m-d", time());
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$array = ($input && $input->post) ? $input->post->getArray() : [];
		$typeService = isset($array['type_service']) ? $array['type_service'] : "";
		$email = isset($array['email']) ? $array['email'] : "";
		$userCount = isset($array['no_of_users']) ? $array['no_of_users'] : 0;
		$numberOtp = isset($array['no_of_otp']) ? $array['no_of_otp'] : 0;

		if ($typeService == 'SMS' || $typeService == 'OOSE')
		{
			$selectCountry = $array['select_country'];

			if ($selectCountry == "singlecountry")
			{
				$whichCountry = $array['select_country'];
			}
		}

		$query = isset($array['user_extra_requirement']) ? $array['user_extra_requirement'] : "";

		if (empty($email))
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_EMAIL'), 'error');

			return;
		}
		else
		{
			$selectCountry = isset($array['select_country']) ? $array['select_country'] : "";
			$whichCountry = isset($array['which_country']) ? $array['which_country'] : "";
			$quoteRequest = new Mo_Tfa_Customer;
			$submitted = json_decode(
				$quoteRequest->submitRequestQuote($typeService, $email, $userCount, $numberOtp, $selectCountry, $whichCountry, $query),
				true
			);

			if (json_last_error() == JSON_ERROR_NONE)
			{
				if (is_array($submitted) && array_key_exists('status', $submitted) && $submitted['status'] == 'ERROR')
				{
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', $submitted['message'], 'error');

					return;
				}
				else
				{
					if ($submitted == false)
					{
						$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG'), 'error');

						return;
					}
					else
					{
						$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG1'));

						return;
					}
				}
			}

			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG2'), 'error');

			return;
		}
	}

	public function register_login_customer()
	{
		$cTime = date("Y-m-d", time());

		// Extract all posted data.
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];

		// Decide if it is registration or login.
		$isRegistering = isset($post['register_or_login']) && $post['register_or_login'] == 'Register' ? true : false;

		if ($isRegistering)
		{
			// Check if password and confirm password matches.
			if (isset($post['password']) && isset($post['confirm_password']))
			{
				if ($post['password'] != $post['confirm_password'])
				{
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_PASSWORD_MSG'), 'error');

					return;
				}
				elseif (strlen($post['password']) < 6)
				{
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_PASSWORD_MSG1'), 'error');

					return;
				}
			}

			// Check if customer already exist.
			$customer = new Mo_Tfa_Customer;
			$checkCustomerResponse = json_decode($customer->checkCustomer(trim($post['email'])));

			if (!is_object($checkCustomerResponse) || !isset($checkCustomerResponse->status) || empty($checkCustomerResponse->status))
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG'), 'error');

				return;
			}
			elseif ($checkCustomerResponse->status == 'TRANSACTION_LIMIT_EXCEEDED')
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_TESTING'), 'error');

				return;
			}
			elseif ($checkCustomerResponse->status == 'CURL_ERROR')
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CURL_MSG'), 'error');

				return;
			}
			elseif ($checkCustomerResponse->status == 'CUSTOMER_NOT_FOUND')
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', "User Not Found", 'error');

				return;
			}
			else
			{
				// Already have an account.
				$this->customerLogin(trim($post['email']), $post['password']);
			}
		}
		else
		{
			// Start login process.
			$this->customerLogin(trim($post['email']), $post['password']);
		}
	}

	public function customerRegister($email, $password, $phone = '')
	{
		$cTime = date("Y-m-d", time());

		// Save email, password, phone and change registration status to OTP.
		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		// Fields to update.
		$fields = array(
			$db->quoteName('email') . ' = ' . $db->quote($email),
			$db->quoteName('password') . ' = ' . $db->quote(base64_encode($password)),
			$db->quoteName('admin_phone') . ' = ' . $db->quote($phone),
		);

		// Conditions for which records should be updated.
		$conditions = array(
			$db->quoteName('id') . ' = 1'
		);
		$query->update($db->quoteName('#__miniorange_tfa_customer_details'))->set($fields)->where($conditions);
		$db->setQuery($query);
		$result = $db->execute();
		$this->sendOtp('sent');

		// Send an otp to the email and save Transaction Id on successful otp transfer.
	}

	public function customerLogin($email, $password)
	{
		$cTime = date("Y-m-d", time());
		$customer = new Mo_Tfa_Customer;
		$customerKeysResponse = json_decode($customer->getCustomerKeys($email, $password));

		if (json_last_error() == JSON_ERROR_NONE)
		{
			if (!is_object($customerKeysResponse) || !isset($customerKeysResponse->id) || empty($customerKeysResponse->id))
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup&tab=login', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG'), 'error');

				return;
			}
			else
			{
				if ($customerKeysResponse->status == 'SUCCESS')
				{
					$currentUser = Factory::getUser();
					commonUtilitiesTfa::saveCustomerDetailsAfterLogin(
						$email,
						$password,
						$customerKeysResponse->phone,
						$customerKeysResponse->id,
						$customerKeysResponse->apiKey,
						$customerKeysResponse->token,
						$customerKeysResponse->appSecret,
						$currentUser->id
					);

					$moUser = new miniOrangeUser;
					$customer = new Mo_Tfa_Customer;
					$response = json_decode($customer->fetchLicense());

					commonUtilitiesTfa::updateLicenseDetails($response, $email);
					$erMsg = Text::_('COM_MINIORANGE_SETUP2FA_ACCOUNT_RETRIEVED');
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', $erMsg);
				}
				else
				{
					$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup&tab=login', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG'), 'error');

					return;
				}
			}
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup&tab=login', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG1'), 'error');

			return;
		}
	}

	public function backToRegisterLogin()
	{
		$cTime = date("Y-m-d", time());
		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		// Fields to update.
		$fields = array(
			$db->quoteName('email') . ' = ' . $db->quote(''),
			$db->quoteName('password') . ' = ' . $db->quote(''),
			$db->quoteName('admin_phone') . ' = ' . $db->quote(''),
			$db->quoteName('registration_status') . ' = ' . $db->quote('not-started'),
			$db->quoteName('transaction_id') . ' = ' . $db->quote('')
		);

		// Conditions for which records should be updated.
		$conditions = array(
			$db->quoteName('id') . ' = 1'
		);

		$query->update($db->quoteName('#__miniorange_tfa_customer_details'))->set($fields)->where($conditions);
		$db->setQuery($query);
		$result = $db->execute();
		$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup');

		return;
	}

	public function resendOtp()
	{
		$cTime = date("Y-m-d", time());
		$this->sendOtp('resent');
	}

	public function sendOtp($sentOrResent)
	{
		$cTime = date("Y-m-d", time());
		$details  = commonUtilitiesTfa::getCustomerDetails();
		$customer = new Mo_Tfa_Customer;
		$response = $customer->sendOtpToken('EMAIL', $details['email'], '', true);
		$response = json_decode($response);

		if ($response->status == 'SUCCESS')
		{
			$this->updateTransactionId($response->txId);
			$application = Factory::getApplication();
			$msgOtp = Text::_('COM_MINIORANGE_SETUP2FA_OTP_SENT') . $sentOrResent . Text::_('COM_MINIORANGE_SETUP2FA_OTP_TO')
				. $details['email'] . Text::_('COM_MINIORANGE_SETUP2FA_ENTER_OTP');
			$application->enqueueMessage($msgOtp, 'success');
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup');

			return;
		}
		else
		{
			commonUtilitiesTfa::plugin_error_log($cTime . " : administrator/component/com_miniorange_twofa/controller/setup_two_factor - In a function sendOtp()." . json_encode($response));
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_OTP_ERROR') . $details['email'], 'error');

			return;
		}
	}

	public function validateOTP()
	{
		$cTime = date("Y-m-d", time());
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$details  = commonUtilitiesTfa::getCustomerDetails();
		$customer = new Mo_Tfa_Customer;
		$response = $customer->validateOtpToken($details['transaction_id'], $post['OTP_token'], true);
		$response = json_decode($response);

		if ($response->status == 'SUCCESS')
		{
			// Create customer.
			$apiResponse = $customer->createCustomer($details['email'], $details['admin_phone'], base64_decode($details['password']));
			$apiResponse = json_decode($apiResponse);

			if ($apiResponse->status == 'SUCCESS')
			{
				$db = MoTfaDb::getDb();
				$query = $db->getQuery(true);
				$currentUser = Factory::getUser();

				// Fields to update.
				$fields = array(
					$db->quoteName('email') . ' = ' . $db->quote($apiResponse->email),
					$db->quoteName('customer_key') . ' = ' . $db->quote($apiResponse->id),
					$db->quoteName('api_key') . ' = ' . $db->quote($apiResponse->apiKey),
					$db->quoteName('customer_token') . ' = ' . $db->quote($apiResponse->token),
					$db->quoteName('app_secret') . ' = ' . $db->quote($apiResponse->appSecret),
					$db->quoteName('login_status') . ' = ' . $db->quote(1),
					$db->quoteName('new_registration') . ' = ' . $db->quote(1),
					$db->quoteName('jid') . ' = ' . $db->quote($currentUser->id),
				);

				// Conditions for which records should be updated.
				$conditions = array(
					$db->quoteName('id') . ' = 1'
				);

				$query->update($db->quoteName('#__miniorange_tfa_customer_details'))->set($fields)->where($conditions);
				$db->setQuery($query);
				$result = $db->execute();
				$currentUser = Factory::getUser();

				$customer = new Mo_Tfa_Customer;
				$response = json_decode($customer->fetchLicense());
				commonUtilitiesTfa::updateLicenseDetails($response, $details['email']);
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_OOE_MSG'));

				return;
			}
			elseif (strcasecmp($apiResponse->status, 'INVALID_EMAIL_QUICK_EMAIL') == 0 || strcasecmp($apiResponse->status, 'INVALID_EMAIL') == 0)
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG2'), 'error');

				return;
			}
			elseif ($apiResponse->status == 'FAILED')
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG3'), 'error');

				return;
			}
			else
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG3'), 'error');

				return;
			}
		}
		elseif ($response->status == 'FAILED')
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_INVALID_OTP'), 'error');

			return;
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_ERROR_MSG3'), 'error');

			return;
		}
	}
	protected static function updateTransactionId($transactionId)
	{
		$cTime = date("Y-m-d", time());
		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		// Fields to update.
		$fields = array(
			$db->quoteName('registration_status') . ' = ' . $db->quote('OTP'),
			$db->quoteName('transaction_id') . ' = ' . $db->quote($transactionId),
		);

		// Conditions for which records should be updated.
		$conditions = array(
			$db->quoteName('id') . ' = 1'
		);
		$query->update($db->quoteName('#__miniorange_tfa_customer_details'))->set($fields)->where($conditions);
		$db->setQuery($query);
		$result = $db->execute();
	}

	public function domain()
	{
		$app   = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$domains = $input->get('domains', '', 'STRING');
		$db = MoTfaDb::getDb();
		$db->transactionStart();
		$app->enqueueMessage('Domains received: ' . $domains, 'message');

		try
		{
			$domainArray = explode("\n", trim($domains));
			$cleanedDomains = [];

			foreach ($domainArray as $domain)
			{
				$domain = trim($domain);

				if (!empty($domain))
				{
					$cleanedDomains[] = $db->quote($domain);
				}
			}

			$query = $db->getQuery(true);
			$query->delete($db->quoteName('#__miniorange_allowed_domains'));
			$db->setQuery($query);
			$db->execute();

			if (!empty($cleanedDomains))
			{
				$query = $db->getQuery(true);
				$query
					->insert($db->quoteName('#__miniorange_allowed_domains'))
					->columns($db->quoteName('domain'))
					->values(implode('), (', $cleanedDomains));
				$db->setQuery($query);
				$db->execute();
			}

			$db->transactionCommit();
			$this->setMessage(Text::_('COM_MINIORANGE_DOMAINS_SAVED_SUCCESS'));
		}
		catch (Exception $e)
		{
			$db->transactionRollback();

			Factory::getApplication()->enqueueMessage($e->getMessage(), 'error');

			$this->setMessage(Text::_('COM_MINIORANGE_DOMAINS_SAVE_FAILED'), 'error');
		}

		$this->setRedirect(Route::_('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=advance_settings', false));
	}

	public function saveTfaSettings()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];

		if (count($post) == 0)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup');

			return;
		}

		$active2FAMethods = array();
		$allTfaMethods = commonUtilitiesTfa::getAllTfaMethods();

		foreach ($allTfaMethods as $key => $value)
		{
			if (isset($post['tfa_method_allowed_' . $key]) && $post['tfa_method_allowed_' . $key] == 'on')
			{
				array_push($active2FAMethods, $key);
			}
		}

		if (commonUtilitiesTfa::isPremiumFeatureRestricted())
		{
			$active2FAMethods = array_values(array_diff($active2FAMethods, commonUtilitiesTfa::getPremiumTfaMethods()));
		}

		$validator = function ($var)
		{
			if ($var == 1 || $var == true || $var == 'on')
			{
				return true;
			}

			return false;
		};

		$kbasetofques1        = Text::_('COM_MINIORANGE_SETUP2FA_KBA1');
		$kbasetofques2        = Text::_('COM_MINIORANGE_SETUP2FA_KBA2');
		$enabledTfa           = isset($post['enable_mo_tfa']) ? $validator($post['enable_mo_tfa']) : 0;
		$enable2faUserType    = isset($post['enable_2fa_user_type']) ? $post['enable_2fa_user_type'] : 'none';
		$inline               = isset($post['enable_mo_tfa_inline']) ? $validator($post['enable_mo_tfa_inline']) : 0;
		$skipTfaForUsers      = isset($post['skip_tfa_for_users']) ? $post['skip_tfa_for_users'] : 0;
		$enableOtpLogin       = isset($post['enable_tfa_passwordless_login']) ? (int) $validator($post['enable_tfa_passwordless_login']) : 0;
		$enableChange2faMethod = isset($post['enable_change_2fa_method']) ? $validator($post['enable_change_2fa_method']) : 0;
		$enableRememberDevice = isset($post['enable_remember_device']) ? $validator($post['enable_remember_device']) : 0;
		$enable2faBackupMethod = isset($post['enable_2fa_backup_method']) ? $validator($post['enable_2fa_backup_method']) : 0;
		$enable2faBackupType  = isset($post['enable_2fa_backup_type']) ? $post['enable_2fa_backup_type'] : 'none';
		$kbaSet1              = isset($post['KBA_set_ques1']) ? trim($post['KBA_set_ques1']) : $kbasetofques1;
		$kbaSet2              = isset($post['KBA_set_ques2']) ? trim($post['KBA_set_ques2']) : $kbasetofques2;

		$details = commonUtilitiesTfa::getCustomerDetails();
		$inlineDisabled = '';

		if ($inline == true && (is_null($details['license_type']) || empty($details['license_type'])))
		{
			// Allow inline TFA for demo accounts.
			$inline = true;
		}

		if (count($active2FAMethods) == 0 && $enabledTfa == true)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=login_settings', Text::_('COM_MINIORANGE_SETUP2FA_DISABLE_ONSITE'), 'warning:');

			return;
		}

		if (count($active2FAMethods) == 1 && $enableChange2faMethod == true)
		{
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=login_settings',
				'You cannot enable <strong>Allow users to change TFA method</strong> if only one TFA method is selected.',
				'warning:'
			);

			return;
		}

		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		// Fields to update.
		$fields = array(
			$db->quoteName('tfa_enabled') . ' = ' . $db->quote($enabledTfa),
			$db->quoteName('tfa_enabled_type') . ' = ' . $db->quote($enable2faUserType),
			$db->quoteName('tfa_halt') . ' = ' . $db->quote($inline),
			$db->quoteName('skip_tfa_for_users') . ' = ' . $db->quote($skipTfaForUsers),
			$db->quoteName('enable_tfa_passwordless_login') . ' = ' . $db->quote($enableOtpLogin),
			$db->quoteName('enable_change_2fa_method') . ' = ' . $db->quote($enableChange2faMethod),
			$db->quoteName('remember_device') . ' = ' . $db->quote($enableRememberDevice),
			$db->quoteName('enable_backup_method') . ' = ' . $db->quote($enable2faBackupMethod),
			$db->quoteName('enable_backup_method_type') . ' = ' . $db->quote($enable2faBackupType),
			$db->quoteName('tfa_kba_set1') . ' = ' . $db->quote($kbaSet1),
			$db->quoteName('tfa_kba_set2') . ' = ' . $db->quote($kbaSet2),
			$db->quoteName('activeMethods') . ' = ' . $db->quote(json_encode($active2FAMethods)),
		);

		// Conditions for which records should be updated.
		$conditions = array(
			$db->quoteName('id') . ' = 1'
		);
		$query->update($db->quoteName('#__miniorange_tfa_settings'))->set($fields)->where($conditions);
		$db->setQuery($query);

		$db->execute();
		$msg = Text::_('COM_MINIORANGE_LOGIN_SETTINGS_SAVES_SUCCESSFULLY');
		$msgType = 'success';
		$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=login_settings', $msg, $msgType);

		return;
	}

	public function saveTfaAdvanceSettings()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$settings = commonUtilitiesTfa::getTfaSettings();
		$passwordlessEnabled = (isset($settings['enable_tfa_passwordless_login']) && $settings['enable_tfa_passwordless_login'] == 1);

		if (count($post) == 0)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup');

			return;
		}

		$tfaEnabledForRoles = array();
		$groups = commonUtilitiesTfa::loadGroups();

		foreach ($groups as $key => $value)
		{
			if (array_key_exists('role_based_tfa_' . str_replace(' ', '_', $value['title']), $post))
			{
				$en = $post['role_based_tfa_' . str_replace(' ', '_', $value['title'])];

				if ($en == 1 || $en == 'on' || $en === true)
				{
					array_push($tfaEnabledForRoles, $value['title']);
				}
			}
		}

		if (count($tfaEnabledForRoles) == 0)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=advance_settings', Text::_('COM_MINIORANGE_SETUP2FA_ROLEBASED_MSG'), 'warning:');

			return;
		}

		$validator = function ($var)
		{
			if ($var == 1 || $var == true || $var == 'on')
			{
				return true;
			}

			return false;
		};

		$ipWhiteList = isset($post['enableIpWhiteListing'])
			? $validator($post['enableIpWhiteListing'])
			: 0;
		$ipBlackList = isset($post['enableIpBlackListing'])
			? $validator($post['enableIpBlackListing'])
			: 0;
		$redirectUrl = isset($post['mo_tfa_user_after_login'])
			? $post['mo_tfa_user_after_login']
			: '';
		$googleAppName = isset($post['mo_tfa_google_app_name']) || empty($post['mo_tfa_google_app_name'])
			? $post['mo_tfa_google_app_name']
			: 'miniOrangeAuth';
		$brandingName = isset($post['branding_name']) && !empty($post['branding_name'])
			? $post['branding_name']
			: 'login';

		$loginWithSecondFactorOnly = isset($post['login_with_second_factor_only'])
			? $validator($post['login_with_second_factor_only'])
			: 0;

		$enableTfaReg = isset($post['enableTfaRegistration'])
			? $validator($post['enableTfaRegistration'])
			: 0;
		$domainList = isset($post['enableTfaDomain'])
			? $validator($post['enableTfaDomain'])
			: 0;
		$enableEmail = isset($post['enableEmailFunctionality'])
			? $validator($post['enableEmailFunctionality'])
			: 0;

		$domainFieldValue = isset($post['mo_tfa_domain']) ? $post['mo_tfa_domain'] : '';

		// Clean domain field: remove spaces around semicolons.
		$domainFieldValue = preg_replace('/\s*;\s*/', ';', $domainFieldValue);
		$domainFieldValue = trim($domainFieldValue);

		$settings['tfaDomainList'] = !empty($domainFieldValue) ? json_encode(explode(";", $domainFieldValue)) : '';

		list($validIps, $invalidIps) = isset($post['mo_tfa_whitelist_ips'])
			? commonUtilitiesTfa::validateIpsInput($post['mo_tfa_whitelist_ips'])
			: commonUtilitiesTfa::validateIpsInput(array());

		list($blackListIPs, $invalidIps) = isset($post['mo_tfa_blacklist_ips'])
			? commonUtilitiesTfa::validateIpsInput($post['mo_tfa_blacklist_ips'])
			: commonUtilitiesTfa::validateIpsInput(array());

		$details = commonUtilitiesTfa::getCustomerDetails();
		$inlineDisabled = '';

		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		// Fields to update.
		$fields = array(
			$db->quoteName('mo_tfa_for_roles') . ' = ' . $db->quote(json_encode($tfaEnabledForRoles)),
			$db->quoteName('enableIpWhiteList') . ' = ' . $db->quote($ipWhiteList),
			$db->quoteName('enableIpBlackList') . ' = ' . $db->quote($ipBlackList),
			$db->quoteName('whiteListedIps') . ' = ' . $db->quote(json_encode($validIps)),
			$db->quoteName('enableTfaRegistration') . ' = ' . $db->quote($enableTfaReg),
			$db->quoteName('enableTfaDomain') . ' = ' . $db->quote($domainList),
			$db->quoteName('tfaDomainList') . ' = ' . $db->quote($settings['tfaDomainList']),
			$db->quoteName('enableEmailFunctionality') . ' = ' . $db->quote($enableEmail),
			$db->quoteName('blackListedIPs') . ' = ' . $db->quote(json_encode($blackListIPs)),
			$db->quoteName('afterLoginRedirectUrl') . ' = ' . $db->quote($redirectUrl),
			$db->quoteName('googleAuthAppName') . ' = ' . $db->quote(urlencode($googleAppName)),
			$db->quoteName('branding_name') . ' = ' . $db->quote($brandingName),
			$db->quoteName('login_with_second_factor_only') . ' = ' . $db->quote($loginWithSecondFactorOnly),
		);

		// Conditions for which records should be updated.
		$conditions = array(
			$db->quoteName('id') . ' = 1'
		);
		$query->update($db->quoteName('#__miniorange_tfa_settings'))->set($fields)->where($conditions);
		$db->setQuery($query);
		$db->execute();

		$app   = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$emailMethod = $input->get('email_method', '', 'STRING');
		$smtpHost = $input->get('smtp_host', '', 'string');
		$smtpPort = $input->get('smtp_port', '', 'int');
		$smtpUsername = $input->get('smtp_username', '', 'string');
		$smtpPassword = $input->get('smtp_password', '', 'string');
		$emailRecipients = $input->getString('email_recipients', 'both');

		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		$query->select('id')
			->from($db->quoteName('#__miniorange_email_settings'));
		$db->setQuery($query);
		$existingId = $db->loadResult();

		if ($existingId)
		{
			$query->clear()
				->update($db->quoteName('#__miniorange_email_settings'))
				->set($db->quoteName('email_method') . ' = ' . $db->quote($emailMethod))
				->set($db->quoteName('smtp_host') . ' = ' . $db->quote($smtpHost))
				->set($db->quoteName('smtp_port') . ' = ' . $db->quote($smtpPort))
				->set($db->quoteName('smtp_username') . ' = ' . $db->quote($smtpUsername))
				->set($db->quoteName('smtp_password') . ' = ' . $db->quote($smtpPassword))
				->set($db->quoteName('recipients') . ' = ' . $db->quote($emailRecipients))
				->where($db->quoteName('id') . ' = ' . (int) $existingId);
		}
		else
		{
			$query->clear()
				->insert($db->quoteName('#__miniorange_email_settings'))
				->columns($db->quoteName(['email_method', 'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'recipients']))
				->values(
					implode(
						',',
						[
							$db->quote($emailMethod),
							$db->quote($smtpHost),
							$db->quote($smtpPort),
							$db->quote($smtpUsername),
							$db->quote($smtpPassword),
							$db->quote($emailRecipients),
						]
					)
				);
		}

		$db->setQuery($query);

		try
		{
			$db->execute();
		}
		catch (Exception $e)
		{
		}

		$msg = Text::_('COM_MINIORANGE_ADV_SETTINGS_SAVES_SUCCESSFULLY');
		$msgType = 'success';

		if (count($invalidIps) > 0)
		{
			$msg = Text::_('COM_MINIORANGE_SETUP2FA_INVALID_IPS');

			foreach ($invalidIps as $value)
			{
				$msg = $msg . '<li>' . $value . '</li>';
			}

			$msg = $msg . '</ul>';
			$msgType = 'error';
		}

		$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=advance_settings', $msg, $msgType);

		return;
	}

	public function configureKBADetails()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app  = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$question1 = trim($post['mo_tfa_ques_1']);
		$answer1   = trim($post['mo_tfa_ans_1']);
		$question2 = trim($post['mo_tfa_ques_2']);
		$answer2   = trim($post['mo_tfa_ans_2']);
		$question3 = trim($post['mo_tfa_ques_3']);
		$answer3   = trim($post['mo_tfa_ans_3']);

		if ($question1 == $question2 || $question1 == $question3 || $question2 == $question3)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', Text::_('COM_MINIORANGE_SETUP2FA_KBA_MSG'), 'error');

			return;
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', Text::_('COM_MINIORANGE_SETUP2FA_KBA_MSG1'), 'success');

			return;
		}
	}

	public function testKBADetails()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app  = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$currentUser = Factory::getUser();
		$user      = new miniOrangeUser;
		$row       = commonUtilitiesTfa::getCustomerDetails();
		$answers   = array();

		for ($i = 1; $i < 3; $i++)
		{
			$tempArr = array(
				"question" => $post['question' . $i],
				"answer" => $post['answer' . $i],
			);
			array_push($answers, $tempArr);
		}

		$response = json_decode($user->validate($currentUser->id, null, 'KBA', $answers));

		if ($response->status == 'SUCCESS')
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', Text::_('COM_MINIORANGE_SETUP2FA_TEST_SUCCESS'));

			return;
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', $response->message, 'error');

			return;
		}
	}

	public function setTfaMethod($tfaMethod)
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$currentUser = Factory::getUser();
		$user = new miniOrangeUser;
		$details = commonUtilitiesTfa::getCustomerDetails();
		$response = json_decode($user->mo2f_update_userinfo($details['email'], $tfaMethod));
		$tfaArray = Mo_Tfa_Utilities::tfaMethodArray();

		if ($response->status == 'SUCCESS')
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'active_method', $tfaMethod);
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor',
				$tfaArray[$tfaMethod]['name'] . Text::_('COM_MINIORANGE_SETUP2FA_ACTIVE_METHOD')
			);

			return;
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', $response->message, 'error');

			return;
		}
	}

	public function testTfaMethod()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post  = ($input && $input->post) ? $input->post->getArray() : [];
		$currentUser = Factory::getUser();
		$tfaMethod = str_replace('mo_tfa_test', '', $post['tfaMethodToTest']);
		$user = new miniOrangeUser;
		$authCodes = array(
			'OOE' => 'EMAIL',
			'OOS' => 'SMS',
			'OOSE' => 'SMS AND EMAIL',
			'KBA' => 'KBA',
			'google' => 'GOOGLE AUTHENTICATOR',
			'MA' => 'MICROSOFT AUTHENTICATOR',
			'AA' => 'AUTHY AUTHENTICATOR',
			'LPA' => 'LASTPASS AUTHENTICATOR',
		);
		$response = json_decode($user->challenge($currentUser->id, $authCodes[$tfaMethod]));

		if ($response->status == 'SUCCESS')
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $response->txId);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&test=' . $tfaMethod);

			return;
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&configuring', $response->message, 'error');

			return;
		}
	}

	public function resendOtpWhileTest()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$currentUser = Factory::getUser();
		$user = new miniOrangeUser;
		$authCodes = array(
			'OOE' => 'EMAIL',
			'OOS' => 'SMS',
			'OOSE' => 'SMS AND EMAIL',
			'KBA' => 'KBA',
		);
		$response = json_decode($user->challenge($currentUser->id, $authCodes[$post['testing']]));

		if ($response->status == 'SUCCESS')
		{
			commonUtilitiesTfa::updateOptionOfUser($currentUser->id, 'transactionId', $response->txId);
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&test=' . $post['testing'],
				Text::_('COM_MINIORANGE_SETUP2FA_OTP_RESEND')
			);

			return;
		}
		else
		{
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&test=' . $post['testing'],
				$response->message,
				'error'
			);

			return;
		}
	}

	public function testTfaMethodValidate()
	{
		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$user = new miniOrangeUser;
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$currentUser = Factory::getUser();
		$response = json_decode($user->validate($currentUser->id, $post['Otp_token'], $post['testing']));

		if ($response->status == 'SUCCESS')
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor', Text::_('COM_MINIORANGE_SETUP2FA_TEST_SUCCESS'));
		}
		else
		{
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=setup_two_factor&test=' . $post['testing'],
				$response->message,
				'error'
			);
		}
	}

	public function checkLicense()
	{
		$cTime = date("Y-m-d", time());
		$customer = new Mo_Tfa_Customer;
		$details = commonUtilitiesTfa::getCustomerDetails();
		$response = json_decode($customer->fetchLicense());
		$miniorangeLexpNotificationSent = isset($details['miniorange_lexp_notification_sent'])
			? $details['miniorange_lexp_notification_sent']
			: 0;
		$licenseExpiryDate = strtotime($details['licenseExpiry']);
		$licenseExpiryFromServer = strtotime($response->licenseExpiry);

		if ($response->status == 'SUCCESS')
		{
			commonUtilitiesTfa::updateLicenseDetails($response, $details['email']);

			if ($licenseExpiryDate < $licenseExpiryFromServer)
			{
				if ($miniorangeLexpNotificationSent)
				{
					$dbTable = '#__miniorange_tfa_customer_details';
					$dbColumns = array(
						'miniorange_fifteen_days_before_lexp' => 0,
						'miniorange_five_days_before_lexp' => 0,
						'miniorange_after_lexp' => 0,
						'miniorange_after_five_days_lexp' => 0,
						'miniorange_lexp_notification_sent' => 0,
					);
					commonUtilitiesTfa::__genDBUpdate($dbTable, $dbColumns);
				}
			}

			$this->triggerNotificationCheck();
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_LICENSE_UPDATE'), 'success');
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', $response->message, 'error');
		}
	}

	private function triggerNotificationCheck()
	{
		$thresholdEmail = 10;
		$thresholdSms = 10;
		$details = commonUtilitiesTfa::getCustomerDetails();
		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true)
			->select($db->quoteName(['emailRemaining', 'smsRemaining']))
			->from($db->quoteName('#__miniorange_tfa_customer_details'))
			->where($db->quoteName('id') . ' = 1');

		$db->setQuery($query);
		$counts = $db->loadAssoc();

		$config = Factory::getConfig();
		$adminEmail = $config->get('mailfrom');

		$transctionUrl = "<a href='" . Mo_Tfa_Utilities::getHostname() . "/moas/login?username=" . $details['email']
			. "&redirectUrl=" . Mo_Tfa_Utilities::getHostname() . "/moas/viewtransactions' target='_blank'>"
			. Text::_("COM_MINIORANGE_VAL_CHECK") . "</a>";

		if ($counts['emailRemaining'] < $thresholdEmail || $counts['smsRemaining'] < $thresholdSms)
		{
			$subject = "Admin Notification: Low Email/SMS Remaining";
			$message = "Your email and SMS remaining counts are low.\n\n" .
					   "Email Remaining: {$counts['emailRemaining']}\n" .
					   "SMS Remaining: {$counts['smsRemaining']}\n\n" .
					   "To view your transactions, please click the following link:\n" . $transctionUrl;

			$this->smtp_mailer($adminEmail, $subject, $message, $adminEmail);
			Factory::getApplication()->enqueueMessage('Notification email sent to admin.', 'message');

			return true;
		}

		return false;
	}

	public function smtp_mailer($to, $subject, $msg, $from)
	{
		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true)
			->select('*')
			->from($db->quoteName('#__miniorange_email_settings'))
			->setLimit(1);
		$db->setQuery($query);
		$smtpSettings = $db->loadObject();

		if (!$smtpSettings)
		{
			return 'Error: SMTP settings not found';
		}

		// phpcs:disable Joomla.NamingConventions.ValidVariableName
		$mail = new PHPMailer;
		$mail->IsSMTP();
		$mail->SMTPAuth = true;
		$mail->SMTPSecure = 'tls';
		$mail->Host = $smtpSettings->smtp_host;
		$mail->Port = $smtpSettings->smtp_port;
		$mail->IsHTML(true);
		$mail->CharSet = 'UTF-8';
		$mail->Username = $smtpSettings->smtp_username;
		$mail->Password = $smtpSettings->smtp_password;
		$mail->SetFrom($from);
		$mail->Subject = $subject;
		$mail->Body = $msg;
		$mail->AddAddress($to);

		$mail->SMTPOptions = array(
			'ssl' => array(
				'verify_peer' => false,
				'verify_peer_name' => false,
				'allow_self_signed' => true
			)
		);

		$mail->SMTPDebug = 2;
		$mail->Debugoutput = 'html';

		if (!$mail->Send())
		{
			return $mail->ErrorInfo;
		}
		else
		{
			return 'Sent';
		}

		// phpcs:enable Joomla.NamingConventions.ValidVariableName
	}

	public function resetUser2FA()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];

		$cTime = date("Y-m-d", time());
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		if (!$isCustomerRegistered)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$email = $post['reset_email'];
		$username = $post['reset_username'];
		$id = UserHelper::getUserId($username);

		if ($id != null)
		{
			$db = MoTfaDb::getDb();
			$query = $db
				->getQuery(true)
				->select('email')
				->from($db->quoteName('#__miniorange_tfa_users'))
				->where($db->quoteName('id') . " = " . $id);
			$db->setQuery($query);
			$email = $db->loadResult();
		}
		else
		{
			$this->setRedirect(
				'index.php?option=com_miniorange_twofa&tab-panel=user_management',
				Text::_('COM_MINIORANGE_SETUP2FA_USER') . $username . Text::_('COM_MINIORANGE_SETUP2FA_NOT_EXIST'),
				'error'
			);

			return;
		}

		$getUser = json_decode(commonUtilitiesTfa::get_user_on_server($email), true);

		if ($getUser['status'] == 'SUCCESS')
		{
			// Delete the user from server if reset the 2FA successfully.
			$response = json_decode(commonUtilitiesTfa::delete_user_from_server($email), true);

			if ($response['status'] == 'SUCCESS')
			{
				// Delete the user from '#__miniorange_tfa_users' tables.
				commonUtilitiesTfa::delete_user_from_joomla_database($email);
				commonUtilitiesTfa::delete_rba_settings_from_database($id);
				$this->setRedirect(
					'index.php?option=com_miniorange_twofa&tab-panel=user_management',
					Text::_('COM_MINIORANGE_SETUP2FA_METHOD') . $username . Text::_('COM_MINIORANGE_SETUP2FA_RESET_SUCCESS')
				);

				return;
			}
			else
			{
				$this->setRedirect(
					'index.php?option=com_miniorange_twofa&tab-panel=user_management',
					Text::_('COM_MINIORANGE_SETUP2FA_RESET_ERROR') . $username . '</strong>.',
					'error'
				);

				return;
			}
		}
		elseif ($getUser['status'] == 'FAILED' && $getUser['message'] == 'Invalid username or email.')
		{
			$row = commonUtilitiesTfa::getMoTfaUserDetails($id);

			if (!empty($row))
			{
				commonUtilitiesTfa::delete_user_from_joomla_database($email);
				commonUtilitiesTfa::delete_rba_settings_from_database($id);
				$this->setRedirect(
					'index.php?option=com_miniorange_twofa&tab-panel=user_management',
					'2FA reset for <strong>' . $username . '</strong> is successful.'
				);

				return;
			}
			else
			{
				$this->setRedirect(
					'index.php?option=com_miniorange_twofa&tab-panel=user_management',
					'There occured some error resetting the 2FA for <strong>' . $username . '</strong>.',
					'error'
				);

				return;
			}
		}

		commonUtilitiesTfa::delete_user_from_joomla_database($email);
		commonUtilitiesTfa::delete_rba_settings_from_database($id);
		$this->setRedirect(
			'index.php?option=com_miniorange_twofa&tab-panel=user_management',
			'2FA reset for <strong>' . $username . '</strong> is successful.'
		);

		return;
	}

	public function removeAccount()
	{
		$cTime = date("Y-m-d", time());
		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		// Fields to update.
		$fields = array(
			$db->quoteName('email') . ' = ' . $db->quote(""),
			$db->quoteName('password') . ' = ' . $db->quote(""),
			$db->quoteName('admin_phone') . ' = ' . $db->quote(""),
			$db->quoteName('customer_key') . ' = ' . $db->quote(""),
			$db->quoteName('customer_token') . ' = ' . $db->quote(""),
			$db->quoteName('api_key') . ' = ' . $db->quote(""),
			$db->quoteName('app_secret') . ' = ' . $db->quote(""),
			$db->quoteName('login_status') . ' = ' . $db->quote(0),
			$db->quoteName('registration_status') . ' = ' . $db->quote("not-started"),
			$db->quoteName('new_registration') . ' = ' . $db->quote(0),
			$db->quoteName('transaction_id') . ' = ' . $db->quote(""),
			$db->quoteName('license_type') . ' = ' . $db->quote(""),
			$db->quoteName('license_plan') . ' = ' . $db->quote(""),
			$db->quoteName('no_of_users') . ' = ' . $db->quote(0),
			$db->quoteName('jid') . ' = ' . $db->quote(0),
			$db->quoteName('smsRemaining') . ' = ' . $db->quote(0),
			$db->quoteName('emailRemaining') . ' = ' . $db->quote(0),
			$db->quoteName('supportExpiry') . ' = ' . $db->quote('0000-00-00 00:00:00'),
			$db->quoteName('licenseExpiry') . ' = ' . $db->quote('0000-00-00 00:00:00'),
			$db->quoteName('fid') . ' = ' . $db->quote(0),
		);

		// Conditions for which records should be updated.
		$conditions = array(
			$db->quoteName('id') . ' = 1'
		);
		$query->update($db->quoteName('#__miniorange_tfa_customer_details'))->set($fields)->where($conditions);
		$db->setQuery($query);
		$db->execute();
		$db1 = MoTfaDb::getDb();
		$query1 = $db1->getQuery(true);

		$query1->delete($db1->quoteName('#__miniorange_tfa_users'));
		$db1->setQuery($query1);
		$db1->execute();
		$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=account_setup', Text::_('COM_MINIORANGE_SETUP2FA_ACCOUNT_REMOVE'), 'success');
	}

	public function updateCssConfig()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];

		if (count($post) == 0)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=popup_design');

			return;
		}

		$newCss = "";
		$radius = isset($post['radius']) ? $post['radius'] : 8;
		$margin = (isset($post['margin']) && $post['margin'] != '0') ? $post['margin'] : 5;
		$bgcolor = isset($post['bgcolor']) ? $post['bgcolor'] : "#FFFFFF";
		$bordertop = isset($post['bordertop']) ? $post['bordertop'] : "#20b2aa";
		$borderbottom = isset($post['borderbottom']) ? $post['borderbottom'] : "#20b2aa";
		$primarybtn = isset($post['primarybtn']) ? $post['primarybtn'] : "#fb9a9a";
		$height = isset($post['height']) ? $post['height'] : "200px";
		$newCss .= 'border-radius:' . $radius . 'px;background-color:' . $bgcolor . ';border-top:' . $margin . 'px '
			. 'solid ' . $bordertop . ';border-bottom:' . $margin . 'px solid ' . $borderbottom . ';min-height:' . $height . 'px;';

		$db = MoTfaDb::getDb();
		$query = $db->getQuery(true);

		// Fields to update.
		$fields = array(
			$db->quoteName('customFormCss') . ' = ' . $db->quote($newCss),
			$db->quoteName('primarybtnCss') . ' = ' . $db->quote($primarybtn),
		);

		// Conditions for which records should be updated.
		$conditions = array(
			$db->quoteName('id') . ' = 1'
		);

		$query->update($db->quoteName('#__miniorange_tfa_settings'))->set($fields)->where($conditions);
		$db->setQuery($query);
		$db->execute();
		$message = Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_MSG');
		$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=popup_design', $message, 'success');
	}

	public function joomlapagination()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$totalEntries = commonUtilitiesTfa::_get_all_login_attempts_count();
		$start      = isset($post['page']) ? $post['page'] : '';
		$order      = isset($post['orderBY']) ? $post['orderBY'] : 'down';
		$noOfEntry = isset($post['no_of_entry']) ? $post['no_of_entry'] : 10;

		$firstVal  = (int) $start * $noOfEntry;
		$firstVal  = ($totalEntries == 0) ? -1 : $firstVal;
		$lastVal   = $noOfEntry + $firstVal;

		if ($lastVal >= $totalEntries)
		{
			$lastVal = $totalEntries;
		}

		$lowId    = (int) $start * $noOfEntry;
		$upperId  = $noOfEntry;
		$firstVal++;
		$data = commonUtilitiesTfa::_get_login_transaction_reports();

		if ($lastVal == $totalEntries)
		{
			echo '<script>
                document.getElementById("next_btn").style.display = "none";              
            </script>';
		}

		$listOfLoginTrans = commonUtilitiesTfa::_get_login_attempts_count($lowId, $upperId, $order);

		$icnt = count($listOfLoginTrans[0]);
		$active2FA = commonUtilitiesTfa::getAllTfaMethods();

		$result = '';
		$result .= '<div class="mo_boot_row" ><div class="mo_boot_col-sm-12" style="overflow:auto;">
            <table class="mo_boot_table mo_otp_trans_table" id="Tfa_table">
            <thead class=" mo_boot_table-hover ">
                    <tr class="header">
                    <th>' . Text::_("COM_MINIORANGE_EMAIL_USERNAME") . '</th>
                    <th>' . Text::_("COM_MINIORANGE_USER_EMAIL") . '</th>
                    <th class="mo_boot_text-center">' . Text::_("COM_MINIORANGE_USER_PHONE") . '</th>
                    <th class="mo_boot_text-center">' . Text::_("COM_MINIORANGE_USER_ROLE") . '</th>
                    <th class="mo_boot_text-center">' . Text::_("COM_MINIORANGE_USER_METHOD") . '</th>
                    <th class="mo_boot_text-center">' . Text::_("COM_MINIORANGE_USER_STATUS") . '</th>
                    <th class="mo_boot_text-center">' . Text::_("COM_MINIORANGE_USER_ACTION") . '</th>
                </tr>
            </thead>
                <tbody style="font-size: 13px;color:black;">';

		foreach ($listOfLoginTrans as $list2)
		{
			foreach ($list2 as $key => $list)
			{
				if (!empty($list['username']) && (!empty($list['email']) || !empty($list['status_of_motfa'])))
				{
					$serialNum = (int) ($key) + 1;
					$result .= '<tr style="line-height: 25px;"><td>' . $list['jUsername'] . '</td>'
						. '<td>' . $list['email'] . '</td>'
						. '<td class="mo_boot_text-center">' . $list['phone'] . '</td>';

					$result .= '<td class="mo_boot_text-center" >' . $list['user_group'] . '</td>';

					if ($list['active_method'] != 'NONE' && !empty($list['active_method']))
					{
						$result .= '<td class="mo_boot_text-center"><strong>' . $active2FA[$list['active_method']]['name'] . '</strong></td>';
					}
					else
					{
						$result .= '<td class="mo_boot_text-center"><strong>None</strong></td>';
					}

					if ($list['status_of_motfa'] == 'active' || $list['status_of_motfa'] == 'five')
					{
						$result .= '<td class="mo_boot_text-center"><label class=" mo_btn-status mo_btn-tfa-enabled">'
							. Text::_("COM_MINIORANGE_USER_ACTIVE") . '</label></td>';
					}
					else
					{
						$result .= '<td class="mo_boot_text-center"><label class="mo_btn-status mo_btn-tfa-disabled">'
							. Text::_("COM_MINIORANGE_USER_INACTIVE") . '</label></td>';
					}

					$result .= '<td>
					<form class="mo_boot_text-center" id="form_user' . $serialNum . '" method="post" action="index.php?option=com_miniorange_twofa&task=setup_two_factor.resetUser2FA">
					<input type="button" name="reset_user" value="Reset" id="reset_user" onclick="getValue(' . $serialNum . ')" class="mo_boot_btn mo_boot_btn-dark" style="height: 30px;padding: 2px;width:66px;">
					<input type="hidden" id="reset_username' . $serialNum . '" name="reset_username" value="' . $list['jUsername'] . '">
					<input type="hidden" id="reset_email' . $serialNum . '" name="reset_email" value="' . $list['email'] . '">
					</form></td></tr>';
				}
			}
		}

		$result .= '</tr>
                    </tbody>
                    </table>
                    </div></div></div><br>
                    <div class="mo_boot_col-sm-6" id="tfa_entries">Showing ' . $firstVal . ' - ' . $lastVal . ' of '
			. "<span id='total_entries'>$totalEntries" . '</span> entries</div>
					<script>

					jQuery(document).ready(function(){
                        var table = document.getElementById("Tfa_table");
                        var tbody = table ? table.getElementsByTagName("tbody")[0] : null;
                        var rowCount = Array.from(document.getElementById("Tfa_table").children[1].children).filter(child => child.style.display !== "none").length;

                    });
					</script>';
		$entries = commonUtilitiesTfa::_get_all_login_attempts_count();

		if ($entries == 0)
		{
			$result .= '<br><br><br><br><br><br><br><br>';
		}
		elseif ($entries == 1)
		{
			$result .= '<br><br><br><br><br><br>';
		}
		elseif ($entries == 2)
		{
			$result .= '<br><br><br><br>';
		}
		elseif ($entries == 3)
		{
			$result .= '<br><br><br>';
		}
		elseif ($entries == 4)
		{
			$result .= '<br>';
		}

		echo $result;
		exit;
	}

	public function exportConfiguration()
	{
		if (!commonUtilitiesTfa::isCustomerRegistered())
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=exportConfiguration', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$tableNames = [
			'#__miniorange_tfa_settings',
			'#__miniorange_tfa_users',
			'#__miniorange_rba_device',
			'#__miniorange_email_settings',
			'#__miniorange_otp_transactions_report',
			'#__miniorange_otp_custom_message',
		];

		require_once JPATH_COMPONENT . '/helpers/Mo_tfa_utility.php';

		Mo_Tfa_Utilities::exportData($tableNames);
	}
	public function saveOTP()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		$otpMethod = $post['login_otp_type'] ?? '';
		$enableOtp = $post['otp_during_registration'] ?? '';

		if (isset($enableOtp) && !empty($enableOtp) && $otpMethod == null)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_ACCOUNT_SELECT_VERIFICATION_METHOD'), 'warning');

			return;
		}

		$customerDetails = commonUtilitiesTfa::getCustomerDetails();
		$regStatus = isset($customerDetails['registration_status']) ? $customerDetails['registration_status'] : 'false';

		if ($isCustomerRegistered)
		{
			if (commonUtilitiesTfa::isPremiumFeatureRestricted($customerDetails))
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_UPGRADE_TO_PREMIUM'), 'warning');

				return;
			}

			$tab = $post['login_otp_type'];
			$tab2 = $post['otp_during_registration'];
			$resend = $post['resend_count'];

			$enableTfaRegistration = isset($post['enableTfaRegistration']) && $post['enableTfaRegistration'] == 'on' ? 1 : 0;

			if (!isset($tab2))
			{
				$tab = 0;
			}

			if (!isset($tab3))
			{
				$tab1 = 0;
			}

			$tabVa = isset($tab) ? $tab : 0;
			$tabVal = isset($tab2) ? $tab2 : 0;

			$dbTable = '#__miniorange_tfa_customer_details';
			$dbColoums = array(
				'registration_otp_type' => $tabVa,
				'enable_during_registration' => $tabVal,
				'resend_otp_count' => $resend,
			);

			$db = MoTfaDb::getDb();
			$query = $db->getQuery(true)
				->update($db->quoteName('#__miniorange_tfa_settings'))
				->set($db->quoteName('enableTfaRegistration') . ' = ' . (int) $enableTfaRegistration);
			$db->setQuery($query)->execute();

			commonUtilitiesTfa::__genDBUpdate($dbTable, $dbColoums);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REG_SETTINGS_SAVES_SUCCESSFULLY'));
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REGISTER_OR_LOGIN_ERROR'), 'error');
		}
	}

	public function saveDomainBlocks()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		$result = commonUtilitiesTfa::getCustomerDetails();
		$regStatus = isset($result['registration_status']) ? $result['registration_status'] : 'false';

		if ($isCustomerRegistered)
		{
			if (commonUtilitiesTfa::isPremiumFeatureRestricted($result))
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_UPGRADE_TO_PREMIUM'), 'warning');

				return;
			}

			// Get the allowed domains from the post.
			$allowDomains = isset($post['mo_otp_allowed_email_domains']) ? $post['mo_otp_allowed_email_domains'] : '';
			$whiteOrBlack = isset($post['white_or_black']) ? $post['white_or_black'] : 0;
			$regRestriction = isset($post['reg_restriction']) ? $post['reg_restriction'] : 0;

			// Remove spaces around semicolons, leaving only semicolons to separate domains.
			$allowDomains = preg_replace('/\s*;\s*/', ';', $allowDomains);
			$allowDomains = trim($allowDomains);

			// Prepare the database columns.
			$dbTable = '#__miniorange_tfa_customer_details';

			if ($regRestriction == 1)
			{
				$dbColoums = array(
					'reg_restriction' => $regRestriction,
					'white_or_black' => $whiteOrBlack,
					'mo_otp_allowed_email_domains' => $allowDomains,
				);
			}
			else
			{
				$dbColoums = array(
					'reg_restriction' => 0,
					'white_or_black' => 0,
					'mo_otp_allowed_email_domains' => '',
				);
			}

			commonUtilitiesTfa::__genDBUpdate($dbTable, $dbColoums);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REG_SETTINGS_SAVES_SUCCESSFULLY'));
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REGISTER_OR_LOGIN_ERROR'), 'error');
		}
	}

	public function saveCustomSettings()
	{
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		$result = commonUtilitiesTfa::getCustomerDetails();
		$regStatus = isset($result['registration_status']) ? $result['registration_status'] : 'false';

		if ($isCustomerRegistered)
		{
			if (commonUtilitiesTfa::isPremiumFeatureRestricted($result))
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_UPGRADE_TO_PREMIUM'), 'warning');

				return;
			}

			$app = Factory::getApplication();
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
			$post = ($input && $input->post) ? $input->post->getArray() : [];
			$defaultCoValues = $post['default_country_code'] ?? '';

			if (empty($defaultCoValues) || $defaultCoValues == Text::_('COM_MINIORANGE_SELECT_COUNTRY_CODE_PLACEHOLDER'))
			{
				$defaultCoCode = 0;
				$defaultCoName = 'Not Selected';
			}
			else
			{
				$countryVal = explode(',', $defaultCoValues);
				$defaultCoCode = isset($countryVal[0]) && is_numeric($countryVal[0]) ? (int) $countryVal[0] : 0;
				$defaultCoName = isset($countryVal[1]) ? $countryVal[1] : 'Not Selected';
			}

			$isBlocked = false;

			if (!empty($defaultCoCode) && $defaultCoCode != '')
			{
				$isBlocked = commonUtilitiesTfa::_is_country_code_blocked($defaultCoCode);
			}

			if ($isBlocked)
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_ALREADY_BLOCKED_COUNTRY_CODE'), 'warning');

				return;
			}

			$dbTable = '#__miniorange_tfa_customer_details';
			$dbColoums = array(
				'mo_default_country_code' => $defaultCoCode,
				'mo_default_country' => $defaultCoName,
			);

			commonUtilitiesTfa::__genDBUpdate($dbTable, $dbColoums);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REG_SETTINGS_SAVES_SUCCESSFULLY'));
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REGISTER_OR_LOGIN_ERROR'), 'error');
		}
	}

	public function block_country_codes()
	{
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();

		$columnName = array('registration_status');
		$result = commonUtilitiesTfa::getCustomerDetails();
		$regStatus = isset($result['registration_status']) ? $result['registration_status'] : 'false';

		if ($isCustomerRegistered)
		{
			if (commonUtilitiesTfa::isPremiumFeatureRestricted($result))
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_UPGRADE_TO_PREMIUM'), 'warning');

				return;
			}

			$app = Factory::getApplication();
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
			$post = ($input && $input->post) ? $input->post->getArray() : [];

			if (isset($post['mo_block_country_code']))
			{
				$post['mo_block_country_code'] = str_replace(' ', '', $post['mo_block_country_code']);
			}

			$check = commonUtilitiesTfa::_is_default_selected($post);

			if ($check)
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_COUNTRY_CODE_BLOCKING'), 'warning');

				return;
			}

			commonUtilitiesTfa::_block_country_code($post);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REG_SETTINGS_SAVES_SUCCESSFULLY'));
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=register_settings', Text::_('COM_MINIORANGE_REGISTER_OR_LOGIN_ERROR'), 'error');
		}
	}

	public function saveCustomMessage()
	{
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();
		$columnName = array('registration_status');
		$result = commonUtilitiesTfa::getCustomerDetails();
		$regStatus = isset($result['registration_status']) ? $result['registration_status'] : 'false';

		if ($isCustomerRegistered)
		{
			$app = Factory::getApplication();
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
			$post = ($input && $input->post) ? $input->post->getArray() : [];
			commonUtilitiesTfa::_save_custom_message($post);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=customise_options', Text::_('COM_MINIORANGE_SETTINGS_SAVES_SUCCESSFULLY'));
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=customise_options', Text::_('COM_MINIORANGE_REGISTER_OR_LOGIN_ERROR'), 'error');
		}
	}

	public function saveCustomPhoneMessage()
	{
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();
		$columnName = array('registration_status');
		$result = commonUtilitiesTfa::getCustomerDetails();
		$regStatus = isset($result['registration_status']) ? $result['registration_status'] : 'false';

		if ($isCustomerRegistered)
		{
			$app = Factory::getApplication();
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
			$post = ($input && $input->post) ? $input->post->getArray() : [];
			commonUtilitiesTfa::_save_custom_phone_message($post);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=customise_options', Text::_('COM_MINIORANGE_SETTINGS_SAVES_SUCCESSFULLY'));
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=customise_options', Text::_('COM_MINIORANGE_REGISTER_OR_LOGIN_ERROR'), 'error');
		}
	}

	public function saveComOTPMessages()
	{
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();
		$columnName = array('registration_status');
		$result = commonUtilitiesTfa::getCustomerDetails();
		$regStatus = isset($result['registration_status']) ? $result['registration_status'] : 'false';

		if ($isCustomerRegistered)
		{
			$app = Factory::getApplication();
			$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
			$post = ($input && $input->post) ? $input->post->getArray() : [];
			commonUtilitiesTfa::_save_com_message($post);
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=customise_options', Text::_('COM_MINIORANGE_SETTINGS_SAVES_SUCCESSFULLY'));
		}
		else
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=customise_options', Text::_('COM_MINIORANGE_REGISTER_OR_LOGIN_ERROR'), 'error');
		}
	}

	public function otp_reports()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$loginReport = commonUtilitiesTfa::_get_all_otp_transaction_count();
		$loginReportCount = commonUtilitiesTfa::_get_otp_transaction_reports_val();

		$refresh = $post['refresh_page'] ?? '';

		if ($refresh == Text::_('COM_MINIORANGE_REFRESH_BUTTON'))
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=otp_report', Text::_('COM_MINIORANGE_REFRESH_MSG'));

			return;
		}

		$download = $post['download_reports'] ?? '';

		if ($download == Text::_('COM_MINIORANGE_DOWNLOAD_BUTTON') && $loginReportCount['verification_method'] != '' && $loginReport != 0)
		{
			commonUtilitiesTfa::_download_reports();
		}
		elseif ($download == Text::_('COM_MINIORANGE_DOWNLOAD_BUTTON'))
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=otp_report', Text::_('COM_MINIORANGE_DOWNLOAD_ERROR_MSG'), 'error');

			return;
		}

		$clearReports = $post['clear_val'] ?? '';

		if ($loginReportCount['verification_method'] != '' && $loginReport != 0)
		{
			if ($clearReports == Text::_('COM_MINIORANGE_CLEAR_BUTTON'))
			{
				$db = MoTfaDb::getDb();
				$db->truncateTable('#__miniorange_otp_transactions_report');
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=otp_report', Text::_('COM_MINIORANGE_CLEAR_SUCCESS_MSG'), 'success');

				return;
			}
			else
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=otp_report', Text::_('COM_MINIORANGE_CLEAR_ERROR_MSG'), 'warning');

				return;
			}
		}
		else
		{
			if ($clearReports == Text::_('COM_MINIORANGE_CLEAR_BUTTON'))
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=otp_report', Text::_('COM_MINIORANGE_CLEAR_WARNING_MSG'), 'error');

				return;
			}
		}
	}

	public function joomlapagination_otp()
	{
		$totalEntries = commonUtilitiesTfa::_get_all_otp_transaction_count();
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];
		$isCustomerRegistered = commonUtilitiesTfa::isCustomerRegistered();
		$start = $post['page'] ?? 0;
		$order = $post['orderBY'] ?? 'down';
		$noOfEntry = $post['no_of_entry'] ?? 10;

		$lowId = $start * $noOfEntry;
		$firstVal = $lowId + 1;
		$lastVal = min($lowId + $noOfEntry, $totalEntries);

		if ($totalEntries == 0)
		{
			$firstVal = 0;
			$lastVal = 0;
		}

		if ($lastVal == $totalEntries)
		{
			echo '<script>document.getElementById("next_btn").style.display = "none";</script>';
		}

		$listOfOtpTrnas = commonUtilitiesTfa::_get_otp_transaction_report($noOfEntry, $lowId, $order);

		$result = '<div class="table-responsive" id="mo_otp_transaction_table">
                    <table id="myTable" class=" mo_boot_table  mo_otp_trans_table">
                    <thead>
                        <tr class="header">
                            <th>' . Text::_("COM_MINIORANGE_OTP_COL_VERIFICATION_METHOD1") . '</th>
                            <th>' . Text::_("COM_MINIORANGE_USER_EMAIL") . '</th>
                            <th>' . Text::_("COM_MINIORANGE_OTP_COL_USER_PHONE") . '</th>
                            <th>' . Text::_("COM_MINIORANGE_OTP_COL_OTP_SENT") . '</th>
                            <th>' . Text::_("COM_MINIORANGE_OTP_COL_OTP_VERIFIED") . '</th>
                            <th>' . Text::_("COM_MINIORANGE_OTP_COL_TIMESTAMP") . '</th>
                        </tr>
                    </thead>
                    <tbody>';

		foreach ($listOfOtpTrnas as $list2)
		{
			foreach ($list2 as $list)
			{
				if (empty($list['user_phone']))
				{
					$list['user_phone'] = '-';
				}

				if ($isCustomerRegistered)
				{
					$result .= '<tr>
                                    <td>' . $list['verification_method'] . '</td>
                                    <td>' . $list['user_email'] . '</td>
                                    <td>' . $list['user_phone'] . '</td>
                                    <td>' . $list['otp_sent'] . '</td>
                                    <td>' . $list['otp_verified'] . '</td>
                                    <td>' . date("M j, Y, g:i:s a", $list['timestamp']) . '</td>
                                </tr>';
				}
				else
				{
					$db = MoTfaDb::getDb();
					$db->truncateTable('#__miniorange_otp_transactions_report');
					$firstVal = 0;
					$lastVal = 0;
					$totalEntries = 0;
				}
			}
		}

		$result .= '</tbody></table></div><br>
                    <div>' . Text::sprintf('COM_SHOWING_NO_OF_ENTRIES', $firstVal, $lastVal, $totalEntries) . '</div>';

		echo $result;
		exit;
	}

	public function importConfiguration()
	{
		$app = Factory::getApplication();

		if (!commonUtilitiesTfa::isCustomerRegistered())
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=exportConfiguration', Text::_('COM_MINIORANGE_SETUP2FA_CONFIG_REGISTER'), 'error');

			return;
		}

		$file = $app->input->files->get('file', null, 'raw');

		if (empty($file['tmp_name']) || (int) $file['error'] !== UPLOAD_ERR_OK)
		{
			$app->enqueueMessage(Text::_('COM_MINIORANGE_FILE_UPLOAD_FAILED'), 'error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=exportConfiguration', false);

			return;
		}

		$uploadedFile = $file['tmp_name'];

		if (!is_uploaded_file($uploadedFile))
		{
			$app->enqueueMessage(Text::_('COM_MINIORANGE_FILE_UPLOAD_FAILED'), 'error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=exportConfiguration', false);

			return;
		}

		$extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));

		if ('json' !== $extension)
		{
			$app->enqueueMessage(Text::_('COM_MINIORANGE_FILE_UPLOAD_FAILED'), 'error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=exportConfiguration', false);

			return;
		}

		$this->processImportFile($uploadedFile);
	}

	public function processImportFile($uploadedFile)
	{
		$realPath = realpath($uploadedFile);

		if (false === $realPath || !is_file($realPath) || !$this->isAllowedImportPath($realPath))
		{
			Factory::getApplication()->enqueueMessage(Text::_('COM_MINIORANGE_FILE_UPLOAD_FAILED'), 'error');
			$this->setRedirect('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=exportConfiguration', false);

			return;
		}

		$jsonContent = file_get_contents($realPath);

		$jsonData = json_decode($jsonContent, true);

		if (json_last_error() !== JSON_ERROR_NONE)
		{
			echo json_encode(['error' => 'Invalid JSON file.']);
			Factory::getApplication()->close();
		}

		foreach ($jsonData as $tableName => $data)
		{
			if (strpos($tableName, 'miniorange_tfa_customer_details') !== false)
			{
				continue;
			}

			// Skip the table if it contains the message "This table is empty.".
			if (isset($data['message']) && $data['message'] === 'This table is empty.')
			{
				continue;
			}

			$this->importTableData($tableName, $data);
		}

		$this->setRedirect('index.php?option=com_miniorange_twofa&view=account_setup&tab-panel=exportConfiguration', Text::_('COM_MINIORANGE_DATA_IMPORTED_SUCCESSFULLY'), 'message');
	}

	private function isAllowedImportPath($realPath)
	{
		$allowedDirs = [];
		$uploadTmpDir = ini_get('upload_tmp_dir');

		if (!empty($uploadTmpDir))
		{
			$resolvedUploadDir = realpath($uploadTmpDir);

			if (false !== $resolvedUploadDir)
			{
				$allowedDirs[] = $resolvedUploadDir;
			}
		}

		$sysTmpDir = realpath(sys_get_temp_dir());

		if (false !== $sysTmpDir)
		{
			$allowedDirs[] = $sysTmpDir;
		}

		foreach ($allowedDirs as $allowedDir)
		{
			$prefix = rtrim($allowedDir, "\\/") . DIRECTORY_SEPARATOR;

			if (0 === stripos($realPath, $prefix))
			{
				return true;
			}
		}

		return false;
	}

	public function importTableData($tableName, $data)
	{
		$db = MoTfaDb::getDb();
		$integerFields = ['email_count', 'sms_count', 'registration_otp_type', 'login_otp_type', 'enable_during_registration'];

		foreach ($data as $row)
		{
			if (!is_array($row))
			{
				echo json_encode(['error' => 'Invalid data format for row in table ' . $tableName]);
				Factory::getApplication()->close();
			}

			$columns = array_keys($row);
			$values = [];

			foreach ($columns as $column)
			{
				$value = $row[$column];

				if (in_array($column, $integerFields))
				{
					if ($value === '' || !is_numeric($value))
					{
						$value = 0;
					}

					$values[] = (int) $value;
				}
				else
				{
					if ($value === '')
					{
						$values[] = $db->quote('');
					}
					else
					{
						$values[] = $db->quote($value);
					}
				}
			}

			$insert = $db->getQuery(true)
				->insert($db->quoteName($tableName))
				->columns($db->quoteName($columns))
				->values(implode(',', $values));

			$updates = [];

			foreach ($columns as $column)
			{
				if ($column === 'id')
				{
					continue;
				}

				$updates[] = $db->quoteName($column) . ' = VALUES(' . $db->quoteName($column) . ')';
			}

			$query = $insert . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);

			$db->setQuery($query);

			try
			{
				$db->execute();
			}
			catch (Exception $e)
			{
				echo json_encode(['error' => $e->getMessage()]);
				Factory::getApplication()->close();
			}
		}
	}

	public function requestTrial()
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$post = ($input && $input->post) ? $input->post->getArray() : [];

		if (empty($post['email']) || empty($post['description']) || empty($post['request_type']))
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_FILL_DETAILS'), 'error');

			return;
		}

		$obj = new Mo_Tfa_Customer;
		$response = $obj->submitTrialRequest(
			$post['request_type'],
			$post['email'],
			'',
			'Joomla Two Factor Authentication',
			$post['description']
		);

		$response = json_decode($response, true);

		if (json_last_error() == JSON_ERROR_NONE)
		{
			if (is_array($response) && array_key_exists('status', $response) && $response['status'] == 'ERROR')
			{
				$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', $response['message'], 'error');

				return;
			}
		}

		if ($response == false)
		{
			$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG'), 'error');

			return;
		}

		$this->setRedirect('index.php?option=com_miniorange_twofa&tab-panel=support', Text::_('COM_MINIORANGE_SETUP2FA_QUERY_MSG1'));

		return;
	}

	// phpcs:enable
}

