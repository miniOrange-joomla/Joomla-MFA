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

/**
 * Interface class that's extended by the email nd phone logic classes.
 * It defines some of the common actions and functions for each of those
 * classes.
 */
abstract class LogicInterface
{
	// Some abstract functions that needs to implemented by each logic class
	abstract public function handleLogic($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth);

	abstract public function handleOtpSent($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content);

	abstract public function handleOtpSentFailed($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth, $content);

	abstract public function getOtpSentMessage();

	abstract public function getOtpSentFailedMessage();

	abstract public function getOtpInvalidFormatMessage();

	abstract public function getIsBlockedMessage();

	abstract public function handleMatched($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth);

	abstract public function handleNotMatched($phoneNumber, $otpType, $fromBoth);

	abstract public function startOtpVerification($userLogin, $userEmail, $phoneNumber, $otpType, $fromBoth);
}
