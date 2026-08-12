<?php
defined('_JEXEC') or die;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Version;
use Joomla\CMS\Factory;
/**
 * @package     Joomla.Component
 * @subpackage  com_miniorange_twofa
 * @author      miniOrange Security Software Pvt. Ltd.
 * @copyright   Copyright (C) 2015 miniOrange (https://www.miniorange.com)
 * @license     GNU General Public License version 3; see LICENSE.txt
 * @contact     info@xecurify.com
 */
jimport('miniorangetfa.utility.MoTfa_api');
class Mo_Tfa_Customer
{

	public function createCustomer($email, $phone, $password)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("statusCode" => 'ERROR', 'error' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR2")));
		}

		$hostname = Mo_Tfa_Utilities::getHostname();
		$url = $hostname . '/moas/rest/customer/add';
		$currentUser = Factory::getUser();

		$fields = array(
			'companyName' => $_SERVER['SERVER_NAME'],
			'areaOfInterest' => 'Joomla 2FA Plugin',
			'firstname' => $currentUser->username,
			'email'    => $email,
			'phone'    => $phone,
			'password' => $password
		);
		$api = new MoTfa_api;

		return $api->makeCurlCall($url, $fields);
	}

	public function getCustomerKeys($email, $password)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("apiKey" => 'CURL_ERROR', 'token' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$hostname = Mo_Tfa_Utilities::getHostname();

		$url = $hostname . "/moas/rest/customer/key";

		$fields = array(
			'email' => $email,
			'password' => $password
		);
		$api = new MoTfa_api;

		return $api->makeCurlCall($url, $fields);
	}

	public static function submitFeedbackForm($email, $phone, $query, $feedbackEmail = '')
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("statusCode" => 'ERROR', 'error' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$url = commonUtilitiesTfa::getApiUrls()['feedback'];

		$subjectEmail       = !empty($feedbackEmail) ? $feedbackEmail : $email;
		$subject            = "MiniOrange Joomla MFA Free Feedback - " . $subjectEmail;

		$query1 = " MiniOrange Joomla MFA Free ";

		$fromEmail = $email;
		$feedbackEmailDisplay = !empty($feedbackEmail) ? $feedbackEmail : $fromEmail;
		$moPluginVersion = commonUtilitiesTfa::GetPluginVersion();
		$jCmsVersion = commonUtilitiesTfa::getJoomlaCmsVersion();
		$phpVersion = phpversion();
		$serverSoftware = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : 'Unknown';
		$webServer = !empty($serverSoftware) ? trim(explode('/', $serverSoftware)[0]) : 'Unknown';
		$query2 = '[Plugin ' . $moPluginVersion . ' | PHP ' . $phpVersion . ' | Joomla Version ' . $jCmsVersion . ' | Web Server ' . $webServer . ']';
		$content = '<div >Hello, <br><br>Company :<a href="' . $_SERVER['SERVER_NAME'] . '" target="_blank" >' . $_SERVER['SERVER_NAME'] . '</a><br><br>Phone Number :' . $phone . '<br><br><b>Admin Email :<a href="mailto:' . $fromEmail . '" target="_blank">' . $fromEmail . '</a></b><br><br><b>Email :<a href="mailto:' . $feedbackEmailDisplay . '" target="_blank">' . $feedbackEmailDisplay . '</a></b><br><br><b>Plugin Deactivated: ' . $query1 . '</b><br><br><b>Reason: ' . $query . '</b><br><br><b>System info: ' . $query2 . '</b></div>';
		$customerKeys = commonUtilitiesTfa::getCustomerKeys(true);
		$customerKey = $customerKeys['customer_key'];

		$fields = array(
			'customerKey'   => $customerKey,
			'sendEmail'     => true,
			'email'         => array(
				'customerKey'   => $customerKey,
				'fromEmail'     => $fromEmail,
				'fromName'      => 'miniOrange',
				'toEmail'       => 'joomlasupport@xecurify.com',
				'toName'        => 'joomlasupport@xecurify.com',
				'subject'       => $subject,
				'content'       => $content
			),
		);

		$api = new MoTfa_api;
		$header = $api->getHttpHeaderArray(true);

		return $api->makeCurlCall($url, $fields, $header);
	}

	public function submitContactUs($qEmail, $qPhone, $query)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$hostname        = Mo_Tfa_Utilities::getHostname();
		$url             = $hostname . "/moas/rest/customer/contact-us";
		$currentUser     = Factory::getUser();
		$phpVersion      = phpversion();
		$jVersion        = new Version;
		$jCmsVersion     = $jVersion->getShortVersion();
		$moPluginVersion = Mo_Tfa_Utilities::getPluginVersion();
		$tzName = '';
		$tzOffset = '';
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;

		if ($input)
		{
			$tzName = $input->getString('moClientTimezone', '');
			$tzOffset = $input->getString('moClientTimezoneOffset', '');
		}

		if ($tzName !== '' || $tzOffset !== '')
		{
			$tzStr = $tzName;

			if ($tzOffset !== '')
			{
				// Minutes behind UTC from JS getTimezoneOffset()
				$offsetMins = (int) $tzOffset;

				// Convert to UTC offset: ahead = positive
				$offsetMins = -$offsetMins;
				$offsetHours = (int) floor($offsetMins / 60);
				$offsetMinsRem = (int) abs($offsetMins % 60);
				$sign = $offsetMins >= 0 ? '+' : '-';
				$tzStr .= ' (UTC' . $sign . sprintf('%02d:%02d', abs($offsetHours), $offsetMinsRem) . ')';
			}

			$timezoneStr = trim($tzStr) !== '' ? $tzStr : 'Unknown';
		}
		else
		{
			$timezoneStr = Factory::getConfig()->get('offset', date_default_timezone_get() ?: 'UTC');
		}

		$query = '[Joomla MFA Free Plugin ' . $jCmsVersion . ' | ' . $moPluginVersion . ' | PHP ' . $phpVersion . '] | timezone: ' . $timezoneStr . ' | ' . $query;

		$fields = array(
			'firstName'         => $currentUser->username,
			'company'           => $_SERVER['SERVER_NAME'],
			'email'             => $qEmail,
			'ccEmail'           => 'joomlasupport@xecurify.com',
			'phone'             => $qPhone,
			'query'             => $query,

		);
		$api = new MoTfa_api;

		return $api->makeCurlCall($url, $fields);
	}

	public function submitTrialRequest($demo, $email, $mobileNumber, $plan, $description)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$hostname = Mo_Tfa_Utilities::getHostname();
		$url = $hostname . '/moas/api/notify/send';
		$customerKeys = commonUtilitiesTfa::getCustomerKeys(true);
		$customerKey = $customerKeys['customer_key'];
		$subject = "MiniOrange Joomla MFA Request for Trial";
		$content = '<div>Hello, 
                  <strong><br><br>Company :</strong><a href="' . $_SERVER['SERVER_NAME'] . '" target="_blank" >' . $_SERVER['SERVER_NAME'] . '</a>
                  <strong><br><br>Email :</strong><a href="mailto:' . $email . '" target="_blank">' . $email . '</a>
                  <strong><br><br>Demo or Trial :</strong>' . $demo . '
                  <strong><br><br>Plugin Info:</strong>[Joomla ' . JVERSION . ' 2FA Plugin | ' . Mo_Tfa_Utilities::getPluginVersion() . ' | PHP ' . phpversion() . ']
                  <strong><br><br>Description:</strong> ' . $description . '</div>';
		$fields = array(
			'customerKey'	=> $customerKey,
			'sendEmail' 	=> true,
			'email' 		=> array(
				'customerKey' 	=> $customerKey,
				'fromEmail' 	    => $email,
				'fromName' 		=> 'miniOrange',
				'toEmail' 		=> 'joomlasupport@xecurify.com',
				'toName' 		=> 'joomlasupport@xecurify.com',
				'subject' 		=> $subject,
				'content' 		=> $content
			),
		);
		$api = new MoTfa_api;
		$httpHeaderArray = $api->getHttpHeaderArray(true);

		return $api->makeCurlCall($url, $fields, $httpHeaderArray);
	}

	public function sendOtpToken($authType, $email, $phone, $isMiniOrange = false)
	{

		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$hostname = Mo_Tfa_Utilities::getHostname();
		$url = $hostname . '/moas/api/auth/challenge';
		$customerKeys = commonUtilitiesTfa::getCustomerKeys($isMiniOrange);
		$customerKey = $customerKeys['customer_key'];
		$apiKey      = $customerKeys['apiKey'];

		if ($authType == "EMAIL")
		{
			$fields = array(
				'customerKey' => $customerKey ,
				'email' => str_replace(" ", "", $email),
				'authType' => $authType,
				'transactionName' => 'Joomla 2FA  Plugin'
			);
		}
		else
		{
			$fields = array(
				'customerKey' => $customerKey,
				'phone' => str_replace(" ", "", $phone),
				'authType' => $authType,
				'transactionName' => 'Joomla 2FA Plugin'
			);
		}

		$api = new MoTfa_api;
		$header = $api->getHttpHeaderArray($isMiniOrange);

		return $api->makeCurlCall($url, $fields, $header);
	}

	public function validateOtpToken($transactionId, $otpToken, $isMiniOrange)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$hostname = Mo_Tfa_Utilities::getHostname();
		$url = $hostname . '/moas/api/auth/validate';

		$customerKeys = commonUtilitiesTfa::getCustomerKeys($isMiniOrange);
		$customerKey = $customerKeys['customer_key'];
		$apiKey      = $customerKeys['apiKey'];
		$fields = array(
			'txId' => $transactionId,
			'token' => str_replace(" ", "", $otpToken),
		);
		$api    = new MoTfa_api;
		$header = $api->getHttpHeaderArray($isMiniOrange);

		return $api->makeCurlCall($url, $fields, $header);
	}

	public function checkCustomer($email)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$hostname = Mo_Tfa_Utilities::getHostname();
		$url = $hostname . "/moas/rest/customer/check-if-exists";

		$fields = array(
			'email'     => $email,
		);
		$api = new MoTfa_api;

		return $api->makeCurlCall($url, $fields);
	}

	public function fetchLicense()
	{
		require_once JPATH_SITE . '/administrator/components/com_miniorange_twofa/helpers/Mo_tfa_utility.php';

		if (!in_array('curl', get_loaded_extensions()))
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$hostname = Mo_Tfa_Utilities::getHostname();
		$url = $hostname . '/moas/rest/customer/license';

		$customerKeys = commonUtilitiesTfa::getCustomerKeys(false);
		$customerKey = $customerKeys['customer_key'];
		$apiKey      = $customerKeys['apiKey'];
		$fields = array (
			'customerId' => $customerKey,
			'applicationName' => 'joomla_2fa_premium_plan'
		);
		$api = new MoTfa_api;

		return $api->makeCurlCall($url, $fields, $api->getHttpHeaderArray());

	}

	public function mo2fGoogleAuthService($email, $googleAuthenticatorType, $googleAuthenticatorName = "")
	{
		$customerKeys = commonUtilitiesTfa::getCustomerKeys();
		$customerKey = $customerKeys['customer_key'];

		$fields = array(
			'customerKey' => $customerKey,
			'username'    => $email,
			'googleAuthenticatorName'   => $googleAuthenticatorName,
			'authenticatorName' => $googleAuthenticatorType,
		);
		$urls = commonUtilitiesTfa::getApiUrls();

		$url = $urls['googleAuthService'];
		$api = new MoTfa_api;
		$httpHeaderArray = $api->getHttpHeaderArray();

		return $api->makeCurlCall($url, $fields, $httpHeaderArray);
	}

	public function requestSetupCall($email, $plan, $description, $callDate, $timeZone)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$url = 'https://login.xecurify.com/moas/api/notify/send';
		$ch = curl_init($url);

		$customerKeys = commonUtilitiesTfa::getCustomerKeys(true);
		$customerKey = $customerKeys['customer_key'];
		$apiKey = $customerKeys['apiKey'];

		$currentTimeInMillis = round(microtime(true) * 1000);
		$stringToHash 		= $customerKey . number_format($currentTimeInMillis, 0, '', '') . $apiKey;
		$hashValue 			= hash("sha512", $stringToHash);
		$customerKeyHeader 	= "Customer-Key: " . $customerKey;
		$timestampHeader 	= "Timestamp: " . number_format($currentTimeInMillis, 0, '', '');
		$authorizationHeader = "Authorization: " . $hashValue;
		$fromEmail 			= $email;
		$currentUserEmail 	= Factory::getUser();
		$adminEmail         = $currentUserEmail->email;

		$subject = "MiniOrange Two Factor Authentication - Screen Share/Call Request";
		$moContent = '<div>Hello, 
                <strong><br><br>Company :</strong><a href="' . $_SERVER['SERVER_NAME'] . '" target="_blank" >' . $_SERVER['SERVER_NAME'] . '</a>
                <strong><br><br>Email :</strong><a href="mailto:' . $email . '" target="_blank">' . $email . '</a>
                <strong><br><br>Time Zone:</strong> ' . $timeZone . '
                <strong><br><br>Date to set up call:</strong> ' . $callDate . '
                <strong><br><br>Issue :</strong> ' . $plan . '
                <strong><br><br>Description:</strong> ' . $description . '</div>';

		$fields = array(
			'customerKey'	=> $customerKey,
			'sendEmail' 	=> true,
			'email' 		=> array(
				'customerKey' 	=> $customerKey,
				'fromEmail' 	=> $fromEmail,
				'fromName' 		=> 'miniOrange',
				'toEmail' 		=> 'joomlasupport@xecurify.com',
				'toName' 		=> 'joomlasupport@xecurify.com',
				'subject' 		=> $subject,
				'content' 		=> $moContent
			),
		);
		$fieldString = json_encode($fields);

		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_ENCODING, "");
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_AUTOREFERER, true);

		curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", $customerKeyHeader,
			$timestampHeader, $authorizationHeader)
		);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $fieldString);
		$content = curl_exec($ch);

		if (curl_errno($ch))
		{
			return json_encode(array("status" => 'ERROR', 'statusMessage' => curl_error($ch)));
		}

		curl_close($ch);

		return ($content);
	}

	public function submitRequestQuote($typeService, $email, $userCount, $numberOtp, $selectCountry, $whichCountry = null, $query = null)
	{
		if (!Mo_Tfa_Utilities::isCurlInstalled())
		{
			return json_encode(array("status" => 'CURL_ERROR', 'statusMessage' => Text::_("COM_MINIORANGE_SETUP2FA_CURL_ERROR1")));
		}

		$url = 'https://login.xecurify.com/moas/api/notify/send';
		$ch = curl_init($url);

		$customerKeys = commonUtilitiesTfa::getCustomerKeys(true);
		$customerKey = $customerKeys['customer_key'];
		$apiKey = $customerKeys['apiKey'];

		$currentTimeInMillis = round(microtime(true) * 1000);
		$stringToHash 		= $customerKey . number_format($currentTimeInMillis, 0, '', '') . $apiKey;
		$hashValue 			= hash("sha512", $stringToHash);
		$customerKeyHeader 	= "Customer-Key: " . $customerKey;
		$timestampHeader 	= "Timestamp: " . number_format($currentTimeInMillis, 0, '', '');
		$authorizationHeader = "Authorization: " . $hashValue;
		$fromEmail 			= $email;
		$currentUserEmail 	= Factory::getUser();
		$adminEmail         = $currentUserEmail->email;
		$subject = "MiniOrange Two Factor Authentication - Request for Quote";
		$content = '
                    <strong>Hello, <br><br>
                    Company :</strong><a href="' . $_SERVER['SERVER_NAME'] . '" target="_blank" >' . $_SERVER['SERVER_NAME'] . '</a><br><br>
                    <strong>Email :</strong><a href="mailto:' . $email . '" target="_blank">' . $email . '</a><br><br>
                    <strong>Quote Requested for OTP through:</strong> ' . $typeService . '<br><br>
                    <strong>Total Number of Users :</strong>' . $userCount . '<br><br>
                    ';

		if ($typeService == 'SMS' || $typeService == 'OOSE')
		{
			$content .= '
                    <strong>Total number of OTP requested:</strong> ' . $numberOtp . '<br><br>
                    <strong>Service Requested for Country:</strong> ' . $selectCountry . '<br>
                    <strong><br>Requested for country:</strong> ' . $whichCountry . '<br><br>
                    ';
		}
		elseif ($typeService == 'Email')
		{
			$content .= '
                    <strong>Total number of OTP requested:</strong> ' . $numberOtp . '<br><br>
                    ';
		}

		$content .= '<strong> Extra Query:</strong> ' . $query . '';

		$fields = array(
		  'customerKey'	=> $customerKey,
		  'sendEmail' 	=> true,
		  'email' 		=> array(
			  'customerKey' 	=> $customerKey,
			  'fromEmail' 	    => $email,
			  'fromName' 		=> 'miniOrange',
			  'toEmail' 		=> 'joomlasupport@xecurify.com',
			  'toName' 		    => 'joomlasupport@xecurify.com',
			  'subject' 		=> $subject,
			  'content' 		=> $content
		  ),
		);
		$fieldString = json_encode($fields);

		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_ENCODING, "");
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_AUTOREFERER, true);

		curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", $customerKeyHeader,
			$timestampHeader, $authorizationHeader)
		);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $fieldString);
		$content = curl_exec($ch);

		if (curl_errno($ch))
		{
			return json_encode(array("status" => 'ERROR', 'statusMessage' => curl_error($ch)));
		}

		curl_close($ch);

		return ($content);
	}
}
