<?php
namespace mail;

class DataObserverLib {

	public static function getAnonymizeTruncate(): array {

		return [
			'mail\\Attachment' => [\data\AnonymizeSetting::TRUNCATE_ALL, 'pièces jointes des e-mails en attente : factures et documents envoyés aux clients'],
			'mail\\Customize' => [\data\AnonymizeSetting::TRUNCATE_EXCEPT_7, 'gabarits d\'e-mail réécrits par les structures, qui y posent IBAN, adresse et téléphone ; sans gabarit, une structure reçoit celui de OTF'],
			'mail\\Email' => [\data\AnonymizeSetting::TRUNCATE_ALL, 'e-mails envoyés, corps et destinataires compris'],
		];

	}

	public static function getAnonymizeRules(): array {

		return [
			'mail\\Contact' => [
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un contact'],
			],
		];

	}

}
?>
