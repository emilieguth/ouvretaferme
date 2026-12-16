<?php
/**
 * Clean user logs
 *
 */
new Page()
	->cron('index', function($data) {

		user\LogLib::clean();

		user\AdminLogLib::clean();

		user\LoginAttemptLib::clean();

		user\ChallengeLib::notifyExpired();
		user\ChallengeLib::clean();

		user\MailCodeLib::clean();

		user\LoginLinkLib::clean();

		user\LogLib::cleanAuto();

		user\UserLib::cleanForgottenPasswordHash();

	}, interval: '0 6 * * *');
?>
