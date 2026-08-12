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
jimport('miniorangetfa.utility.commonUtilitiesTfa');
$lang = Factory::getLanguage();
$lang->load('plg_user_miniorangesendotp', JPATH_ADMINISTRATOR);

/**
 * This class handles all the email related logic for OTP Verification
 * Process the email address and starts the Email verification process.
 */
class EmailLogic extends LogicInterface
{
	/**
	 * This function is called to handle Email Verification request. Processes
	 * the request and starts the OTP Verification process.
	 *
	 * @param   string  $userLogin     Username of the user
	 * @param   string  $userEmail     Email of the user
	 * @param   string  $phoneNumber   Phone number of the user
	 * @param   string  $otpType       Email or sms verification
	 * @param   bool    $fromBoth      Has user enabled from both
	 * @param   int     $resend        Resend flag
	 */
	public function handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend = 0)
	{
		$this->startOtpVerification($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend);
	}

	/**
	 * This function is called to handle Email Verification request. Processes
	 * the request and starts the OTP Verification process to send OTP to user's
	 * email address.
	 *
	 * @param   string  $userLogin     Username of the user
	 * @param   string  $userEmail     Email of the user
	 * @param   string  $phoneNumber   Phone number of the user
	 * @param   string  $otpType       Email or sms verification
	 * @param   bool    $fromBoth      Has user enabled from both
	 * @param   int     $resend        Resend flag
	 */
	public function startOtpVerification($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend = 0)
	{
		$session = Factory::getSession();
		$counter = $session->get('test-refresh');
		$temp    = $session->get('reset-refresh');

		if ($otpType == "otp_over_email_and_sms")
		{
			$session->set('otp_type', "otp_over_email_and_sms");
			$session->set('inEmail', "yes");
		}

		$temp = ($temp == null) ? 0 : $temp;

		if ($counter === null)
		{
			$session->set('test-refresh', 1);

			$content = MoOTPConstants::MO_TEST_MODE
				? array('status' => 'SUCCESS', 'txId' => MoUtility::rand())
				: json_decode(MocURLOTP::moSendOtpToken('EMAIL', $userEmail, ''), true);

			$session->set('transaction_id_email', $content['txId']);
		}
		elseif ($resend != 0 && ($temp === null || $resend == $temp + 1))
		{
			$session->set('reset-refresh', $temp + 1);

			$content = MoOTPConstants::MO_TEST_MODE
				? array('status' => 'SUCCESS', 'txId' => MoUtility::rand())
				: json_decode(MocURLOTP::moSendOtpToken('EMAIL', $userEmail, ''), true);

			$session->set('transaction_id_email', $content['txId']);
		}
		else
		{
			$content = array('status' => 'SUCCESS', 'txId' => $session->get('transaction_id_email'));
		}

		$otpStatus = $content['status'] ?? 'FAILED';
		$session->set('otp_status', $otpStatus);

		switch ($content['status'])
		{
			case 'SUCCESS':
				$this->handleOtpSent($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content);
				break;

			default:
				$this->handleOtpSentFailed($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content);
				break;
		}
	}

	/**
	 * This function is called to handle what needs to be done when OTP sending is successful.
	 *
	 * @param   string  $userLogin     Username of the user
	 * @param   string  $userEmail     Email of the user
	 * @param   string  $phoneNumber   Phone number of the user
	 * @param   string  $otpType       Email or sms verification
	 * @param   bool    $fromBoth      Has user enabled from both
	 * @param   array   $content       The json decoded response from server
	 */
	public function handleOtpSent($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content)
	{
		MoUtility::checkSession();
		$session = Factory::getSession();
		$session->set('test', $content['txId']);
		$message = str_replace("##email##", $userEmail, $this->getOtpSentMessage());

		miniorangeSiteOtpValidationForm($userLogin, $userEmail, $phoneNumber, $message, $otpType, $fromBoth);
	}

	/**
	 * This function is called to handle what needs to be done when OTP sending fails.
	 *
	 * @param   string  $userLogin     Username of the user
	 * @param   string  $userEmail     Email of the user
	 * @param   string  $phoneNumber   Phone number of the user
	 * @param   string  $otpType       Email or sms verification
	 * @param   bool    $fromBoth      Has user enabled from both
	 * @param   array   $content       The json decoded response from server
	 */
	public function handleOtpSentFailed($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content)
	{
		$message = str_replace("##email##", $userEmail, $this->getOtpSentFailedMessage());
		miniorangeSiteOtpValidationForm(null, null, null, $message, $otpType, $fromBoth);
	}

	/**
	 * Get the success message to be shown to the user when OTP was sent successfully.
	 */
	public function getOtpSentMessage()
	{
		$result                    = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
		$customSuccessEmailMessage = isset($result['mo_custom_email_success_message']) ? $result['mo_custom_email_success_message'] : '';

		if (!empty($customSuccessEmailMessage))
		{
			return $customSuccessEmailMessage;
		}

		return MoMessages::showMessage('OTP_SENT_EMAIL');
	}

	/**
	 * Get the error message to be shown to the user when there was an error sending OTP.
	 */
	public function getOtpSentFailedMessage()
	{
		$result                    = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
		$customSuccessEmailMessage = isset($result['mo_custom_email_error_message']) ? $result['mo_custom_email_error_message'] : '';

		if (!empty($customSuccessEmailMessage))
		{
			return $customSuccessEmailMessage;
		}

		return MoMessages::showMessage('ERROR_OTP_EMAIL');
	}

	/**
	 * Function decides what message needs to be shown when a blocked email domain is entered.
	 */
	public function getIsBlockedMessage()
	{
		return MoMessages::showMessage('ERROR_EMAIL_BLOCKED');
	}

	/**
	 * Get OTP Invalid email format.
	 */
	public function getOtpInvalidFormatMessage()
	{
		return;
	}

	/**
	 * Handle when email/phone number don't match the required format.
	 */
	public function handleNotMatched($phoneNumber, $otpType, $fromBoth)
	{
		return;
	}

	/**
	 * Handle when email/phone number does match the required format.
	 */
	public function handleMatched($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth)
	{
		return;
	}
}

$GLOBALS['emailLogic'] = new EmailLogic;
