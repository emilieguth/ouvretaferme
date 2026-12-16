<?php
namespace mail;

/**
 * Les e-mails que déclare un package publié : il ne peut pas répondre à un événement de ce package, retiré de
 * l'export public, sans y laisser un observateur qui nomme un package absent. C'est donc celui-ci qui lui pose la question.
 */
class MailObserverLib {

	public static function getCustomizeTypes(): array {
		return [
			...\learning\DateEnrollmentLib::getCustomizeTypes(),
			...\learning\EnrollmentLib::getCustomizeTypes(),
			...\learning\ShareLib::getCustomizeTypes()
		];
	}

}
?>
