<?php
namespace quotation;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'quotation\\Collect' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'nom d\'une collecte, écrit par le réseau'],
				'description' => [\data\AnonymizeSetting::CLEAR, 'texte libre, que le réseau adresse aux fermes'],
				'hash' => [\data\AnonymizeSetting::KEEP, 'cinq signes tirés au hasard de l\'adresse publique d\'une collecte, uniques par réseau'],
				'departments' => [\data\AnonymizeSetting::KEEP, 'départements du périmètre d\'une collecte'],
				'token' => [\data\AnonymizeSetting::SECRET, 'jeton du lien d\'une collecte'],
				'word' => [\data\AnonymizeSetting::CLEAR, 'mot que le réseau adresse aux fermes avec le relevé de la collecte'],
			],
			'quotation\\CollectArea' => [
				'area' => [\data\AnonymizeSetting::KEEP, 'zone géographique de la mercuriale'],
			],
			'quotation\\CollectDaily' => [
				'area' => [\data\AnonymizeSetting::KEEP, 'zone géographique de la mercuriale'],
			],
			'quotation\\CollectPrice' => [
				'area' => [\data\AnonymizeSetting::KEEP, 'zone géographique de la mercuriale'],
			],
			'quotation\\CommunityMail' => [
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un contact'],
			],
			'quotation\\CommunityQuotation' => [
				'seasonMonths' => [\data\AnonymizeSetting::KEEP, 'mois de saison qu\'un réseau donne à une cotation de la mercuriale générale'],
			],
			'quotation\\Invitation' => [
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un invité'],
				'token' => [\data\AnonymizeSetting::SECRET, 'jeton d\'invitation'],
			],
			'quotation\\Quotation' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'produit de la mercuriale'],
				'aliases' => [\data\AnonymizeSetting::KEEP, 'produit de la mercuriale'],
				'seasonMonths' => [\data\AnonymizeSetting::KEEP, 'mois de saison'],
			],
			'quotation\\Reference' => [
				'area' => [\data\AnonymizeSetting::KEEP, 'zone géographique de la mercuriale'],
			],
			'quotation\\ReferenceDaily' => [
				'area' => [\data\AnonymizeSetting::KEEP, 'zone géographique de la mercuriale'],
			],
			'quotation\\Respondent' => [
				'area' => [\data\AnonymizeSetting::KEEP, 'zone géographique de la mercuriale'],
				'quotations' => [\data\AnonymizeSetting::KEEP, 'prix relevés'],
			],
			'quotation\\Response' => [
				'name' => [\data\AnonymizeSetting::FAKE, 'nom d\'un répondant', 'Répondant'],
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un répondant'],
				'legalPostcode' => [\data\AnonymizeSetting::KEEP, 'code postal seul, à la maille de la mercuriale'],
				'token' => [\data\AnonymizeSetting::SECRET, 'jeton de réponse'],
			],
			'quotation\\Sector' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'secteur de la mercuriale'],
				'production' => [\data\AnonymizeSetting::KEEP, 'secteur de la mercuriale'],
			],
		];

	}

}
?>
