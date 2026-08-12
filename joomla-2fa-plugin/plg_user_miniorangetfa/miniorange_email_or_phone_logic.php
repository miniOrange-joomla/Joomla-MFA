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
 * This class handles the logic for OTP over Email or SMS Verification
 * Process the email address or contact number and starts the verification process.
 */
class EmailOrPhoneLogic extends LogicInterface
{
	/**
	 * Handle Email or phone Verification request.
	 *
	 * @param   string  $userLogin     Username of the user
	 * @param   string  $userEmail     Email of the user
	 * @param   string  $phoneNumber   Phone number of the user
	 * @param   string  $otpType       Email or sms verification
	 * @param   bool    $fromBoth      Has user enabled from both
	 * @param   int     $resendOtp     Resend flag
	 */
	public function handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resendOtp = 0)
	{
		$this->startOtpVerification($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resendOtp);
	}

	/**
	 * Start the OTP Verification process to send OTP to user's email or phone.
	 *
	 * @param   string  $userLogin     Username of the user
	 * @param   string  $userEmail     Email of the user
	 * @param   string  $phoneNumber   Phone number of the user
	 * @param   string  $otpType       Email or sms verification
	 * @param   bool    $fromBoth      Has user enabled from both
	 * @param   int     $resendOtp     Resend flag
	 */
	public function startOtpVerification($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $resendOtp = 0)
	{
		$session = Factory::getSession();
		$counter = $session->get('both-refresh');
		$temp    = $session->get('reset-refresh');
		$temp    = ($temp == null) ? 0 : $temp;

		if ($counter == null)
		{
			$session->set('both-refresh', 1);
			$content = MoOTPConstants::MO_TEST_MODE ? array('status' => 'SUCCESS', 'txId' => MoUtility::rand())
				: json_decode(MocURLOTP::moSendOtpToken('BOTH', $userEmail, $phoneNumber), true);
			$session->set('transaction_id_email', $content['txId']);
		}
		elseif ($resendOtp != 0 && ($temp == null || $resendOtp != $temp))
		{
			$session->set('reset-refresh', $temp + 1);
			$content = MoOTPConstants::MO_TEST_MODE ? array('status' => 'SUCCESS', 'txId' => MoUtility::rand())
				: json_decode(MocURLOTP::moSendOtpToken('BOTH', $userEmail, $phoneNumber), true);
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
		$target  = ["##phone##", "##email##"];
		$replace = [$phoneNumber, $userEmail];
		$message = str_replace($target, $replace, $this->getOtpSentMessage());
		miniorangeSiteOtpValidationForm($userLogin, $userEmail, $phoneNumber, $message, $otpType, $fromBoth);
	}

	/**
	 * Handle what needs to be done when OTP sending fails.
	 */
	public function handleOtpSentFailed($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content)
	{
		$target  = ["##phone##", "##email##"];
		$replace = [$phoneNumber, $userEmail];
		$message = str_replace($target, $replace, $this->getOtpSentFailedMessage());
		miniorangeSiteOtpValidationForm(null, null, null, $message, $otpType, $fromBoth);
	}

	/**
	 * Get the success message to be shown to the user when OTP was sent successfully.
	 */
	public function getOtpSentMessage()
	{
		return MoMessages::showMessage('OTP_SENT_EMAIL_OR_PHONE');
	}

	/**
	 * Get the error message to be shown to the user when there was an error sending OTP.
	 */
	public function getOtpSentFailedMessage()
	{
		return MoMessages::showMessage('ERROR_OTP_EMAIL_OR_PHONE');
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

$GLOBALS['emailOrPhoneLogic'] = new EmailOrPhoneLogic;
