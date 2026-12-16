<?php
namespace quotation;

/**
 * Les e-mails que le réseau personnalise depuis ses relevés de prix.
 */
class MailObserverLib {

	public static function getCustomizeTypes(): array {
		return CommunityMailLib::getCustomizeTypes();
	}

}
?>
