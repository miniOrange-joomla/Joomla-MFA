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

/**
 * This class handles all the phone related logic for OTP Verification
 * Process the phone number and starts the Phone verification process.
 */
class PhoneLogic extends LogicInterface
{
	/**
	 * This function is called to handle Phone Verification request.
	 *
	 * @param   string  $userLogin     Username of the user
	 * @param   string  $userEmail     Email of the user
	 * @param   string  $phoneNumber   Phone number of the user
	 * @param   string  $otpType       Phone or sms verification
	 * @param   bool    $fromBoth      Has user enabled from both
	 * @param   int     $resend        Resend flag
	 */
	public function handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend = 0)
	{
		$this->startOtpVerification($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resend);
	}

	/**
	 * This function starts the OTP Verification process to send OTP to user's phone.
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
		$counter = $session->get('phone-test-refresh');
		$temp    = $session->get('reset-refresh');

		if ($otpType == 'otp_over_email_and_sms')
		{
			$session->set('otp_type', "otp_over_email_and_sms");
			$session->set('inPhone', 'yes');
		}

		$temp = ($temp == null) ? 0 : $temp;

		if ($counter == null)
		{
			$session->set('phone-test-refresh', 1);
			$content = MoOTPConstants::MO_TEST_MODE ? array('status' => 'SUCCESS', 'txId' => MoUtility::rand())
				: json_decode(MocURLOTP::moSendOtpToken('SMS', null, $phoneNumber), true);

			$session->set('transaction_id_email', $content['txId']);
		}
		elseif ($resend != 0 && ($temp == null || $resend != $temp))
		{
			$session->set('reset-refresh', $temp + 1);
			$content = MoOTPConstants::MO_TEST_MODE ? array('status' => 'SUCCESS', 'txId' => MoUtility::rand())
				: json_decode(MocURLOTP::moSendOtpToken('SMS', null, $phoneNumber), true);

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
	 * Handle what needs to be done when OTP sending is successful.
	 */
	public function handleOtpSent($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content)
	{
		MoUtility::checkSession();
		$session = Factory::getSession();
		$session->set('test', $content['txId']);
		$message = str_replace("##phone##", $phoneNumber, $this->getOtpSentMessage());
		miniorangeSiteOtpValidationForm($userLogin, $userEmail, $phoneNumber, $message, $otpType, $fromBoth);
	}

	/**
	 * Handle what needs to be done when OTP sending fails.
	 */
	public function handleOtpSentFailed($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content)
	{
		$message = str_replace("##phone##", $phoneNumber, $this->getOtpSentFailedMessage());
		miniorangeSiteOtpValidationForm(null, null, null, $message, $otpType, $fromBoth);
	}

	/**
	 * Get the success message to be shown to the user when OTP was sent successfully.
	 */
	public function getOtpSentMessage()
	{
		$result                    = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
		$customSuccessPhoneMessage = isset($result['mo_custom_phone_success_message']) ? $result['mo_custom_phone_success_message'] : '';

		if (!empty($customSuccessPhoneMessage))
		{
			return $customSuccessPhoneMessage;
		}

		return MoMessages::showMessage('OTP_SENT_PHONE');
	}

	/**
	 * Get the error message to be shown to the user when there was an error sending OTP.
	 */
	public function getOtpSentFailedMessage()
	{
		$result                   = commonUtilitiesTfa::__getDBValuesWOArray('#__miniorange_otp_custom_message');
		$customFailedPhoneMessage = isset($result['mo_custom_phone_error_message']) ? $result['mo_custom_phone_error_message'] : '';

		if (!empty($customFailedPhoneMessage))
		{
			return $customFailedPhoneMessage;
		}

		return MoMessages::showMessage('ERROR_OTP_PHONE');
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

$GLOBALS['phoneLogic'] = new PhoneLogic;
