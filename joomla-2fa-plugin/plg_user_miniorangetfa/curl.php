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
jimport('miniorangetfa.utility.commonUtilitiesTfa');

class MocURLOTP
{
	public static function moSendOtpToken($authType, $email = '', $phone = '')
	{
		require_once JPATH_ROOT . DIRECTORY_SEPARATOR . 'administrator' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR .
			'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'mo_otp_utility.php';

		$url = MoOTPConstants::HOSTNAME . '/moas/api/auth/challenge';

		$customerKeys = commonUtilitiesTfa::getCustomerKeys();
		$customerKey = isset($customerKeys['customer_key']) ? $customerKeys['customer_key'] : "";
		$apiKey      = isset($customerKeys['apiKey']) ? $customerKeys['apiKey'] : "";

		if ($customerKey == null || $apiKey == null)
		{
			return json_encode(array('status' => 'FAILED'));
		}

		$fields = array(
			'customerKey' => $customerKey,
			'email' => $email,
			'phone' => $phone,
			'authType' => $authType,
			'transactionName' => MoOTPConstants::AREA_OF_INTEREST
		);

		$json = json_encode($fields);
		$authHeader = self::createAuthHeader($customerKey, $apiKey);
		$response = self::callAPI($url, $json, $authHeader);

		return $response;
	}

	public static function validateOtpToken($transactionId, $otpToken)
	{
		require_once JPATH_ROOT . DIRECTORY_SEPARATOR . 'administrator' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR .
			'com_miniorange_twofa' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'mo_otp_utility.php';

		$url = MoOTPConstants::HOSTNAME . '/moas/api/auth/validate';
		$customerKeys = commonUtilitiesTfa::getCustomerKeys();

		$customerKey = $customerKeys['customer_key'];
		$apiKey      = $customerKeys['apiKey'];

		$fields = array(
			'txId' => $transactionId,
			'token' => $otpToken,
		);
		$json = json_encode($fields);
		$authHeader = self::createAuthHeader($customerKey, $apiKey);
		$response = self::callAPI($url, $json, $authHeader);

		return $response;
	}

	public static function checkCustomerLn($customerKey, $apiKey)
	{

		$url = MoOTPConstants::HOSTNAME . '/moas/rest/customer/license';
		$fields = array(
			'customerId' => $customerKey,
			'applicationName' => MoOTPConstants::APPLICATION_NAME,
			'licenseType' => !MoUtility::micr() ? 'DEMO' : 'PREMIUM',
		);

		$json = json_encode($fields);
		$authHeader = self::createAuthHeader($customerKey, $apiKey);
		$response = self::callAPI($url, $json, $authHeader);

		return $response;
	}

	private static function createAuthHeader($customerKey, $apiKey)
	{
		$currentTimestampInMillis = round(microtime(true) * 1000);
		$currentTimestampInMillis = number_format($currentTimestampInMillis, 0, '', '');

		$stringToHash = $customerKey . $currentTimestampInMillis . $apiKey;
		$authHeader = hash("sha512", $stringToHash);

		$header = array(
			"Content-Type: application/json",
			"Customer-Key: $customerKey",
			"Timestamp: $currentTimestampInMillis",
			"Authorization: $authHeader"
		);

		return $header;
	}

	private static function callAPI($url, $jsonString, $headers = array("Content-Type: application/json"))
	{
		$ch = curl_init($url);

		if (defined('WP_PROXY_HOST') && defined('WP_PROXY_PORT')
			&& defined('WP_PROXY_USERNAME') && defined('WP_PROXY_PASSWORD'))
		{
			curl_setopt($ch, CURLOPT_PROXY, WP_PROXY_HOST);
			curl_setopt($ch, CURLOPT_PROXYPORT, WP_PROXY_PORT);
			curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
			curl_setopt($ch, CURLOPT_PROXYUSERPWD, WP_PROXY_USERNAME . ':' . WP_PROXY_PASSWORD);
		}

		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($ch, CURLOPT_ENCODING, "");
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_AUTOREFERER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, 0);
		curl_setopt($ch, CURLOPT_MAXREDIRS, 10);

		if (!is_null($headers))
		{
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		}

		curl_setopt($ch, CURLOPT_POST, true);

		if (!is_null($jsonString))
		{
			curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonString);
		}

		$content = curl_exec($ch);

		if (curl_errno($ch))
		{
			$errorMsg = 'Request Error: ' . curl_error($ch);
			curl_close($ch);

			return json_encode(array('status' => 'FAILED', 'message' => $errorMsg));
		}

		curl_close($ch);

		return $content;
	}
}
