<?php
namespace quotation;

class CommunityMail extends CommunityMailElement {

	// Les e-mails que le réseau personnalise (`CommunityMailLib::getCustomizeTypes()`), stockés tels
	// quels dans `mailCustomize.type`.
	const CUSTOMIZE_REQUEST = 'quotation-request';
	const CUSTOMIZE_REMINDER = 'quotation-reminder';
	const CUSTOMIZE_INVITATION = 'quotation-invitation';
	const CUSTOMIZE_REPORT = 'quotation-report';
	const CUSTOMIZE_RESPONSE = 'quotation-response';

	const CUSTOMIZE_TYPES = [
		self::CUSTOMIZE_REQUEST,
		self::CUSTOMIZE_REMINDER,
		self::CUSTOMIZE_INVITATION,
		self::CUSTOMIZE_REPORT,
		self::CUSTOMIZE_RESPONSE
	];

	// Les deux raccourcis qui cochent les fermes à qui écrire (`CommunityLib::fillMessageTargets()`).
	const MESSAGE_UNANSWERED = 'unanswered';
	const MESSAGE_ANSWERED = 'answered';

	public function canRead(): bool {
		return TRUE;
	}

}
?>