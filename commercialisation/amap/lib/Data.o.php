<?php
namespace amap;

class DataObserverLib {

	public static function getAnonymizeRules(): array {

		return [
			'amap\\Configuration' => [
				'formFields' => [\data\AnonymizeSetting::KEEP, 'définition des champs du formulaire, pas les réponses'],
				'duties' => [\data\AnonymizeSetting::KEEP, 'liste des permanences'],
				'features' => [\data\AnonymizeSetting::KEEP, 'réglage'],
				'startPostponed' => [\data\AnonymizeSetting::KEEP, 'réglage, les étapes de la mise en route remises à plus tard'],
				'charter' => [\data\AnonymizeSetting::CLEAR, 'charte rédigée par le collectif, qui le nomme'],
				'charterFile' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier privé du stockage, remplacé par la même empreinte salée que sa ligne de media\\Media, pour que les deux se rejoignent encore', 'amap-charter'],
				'formWelcome' => [\data\AnonymizeSetting::CLEAR, 'texte du bureau en tête du formulaire public, qui nomme le collectif'],
				'membershipMethods' => [\data\AnonymizeSetting::KEEP, 'moyens de règlement acceptés pour la cotisation, un réglage'],
				'membershipCheckOrder' => [\data\AnonymizeSetting::FAKE, 'ordre du chèque de cotisation, qui nomme le collectif', 'Ordre'],
				'membershipIban' => [\data\AnonymizeSetting::CLEAR, 'IBAN du collectif, coordonnée bancaire'],
				'membershipTransferLabel' => [\data\AnonymizeSetting::FAKE, 'libellé du virement de cotisation, qui nomme le collectif', 'Libellé'],
			],
			'amap\\Contract' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'intitulé de contrat, qui nomme une offre'],
				'description' => [\data\AnonymizeSetting::CLEAR, 'description rédigée par la structure productrice, qui peut la nommer'],
				'paymentDates' => [\data\AnonymizeSetting::KEEP, 'échéancier de règlement, des dates'],
				'paymentCounts' => [\data\AnonymizeSetting::KEEP, 'nombres de règlements proposés, un réglage'],
				'paymentMethods' => [\data\AnonymizeSetting::KEEP, 'moyens de règlement acceptés, un réglage'],
				'paymentMethodDefault' => [\data\AnonymizeSetting::KEEP, 'moyen de règlement par défaut des échéances, un réglage'],
				'paymentCheckOrder' => [\data\AnonymizeSetting::FAKE, 'ordre du chèque, qui nomme la structure ou la personne bénéficiaire', 'Ordre'],
				'paymentIban' => [\data\AnonymizeSetting::CLEAR, 'IBAN du contrat, coordonnée bancaire'],
				'paymentTransferLabel' => [\data\AnonymizeSetting::FAKE, 'libellé du virement, qui nomme la structure', 'Libellé'],
				'conditions' => [\data\AnonymizeSetting::CLEAR, 'conditions rédigées par la structure productrice, qui la nomme'],
			],
			'amap\\DistributionContent' => [
				'content' => [\data\AnonymizeSetting::KEEP, 'contenu d\'un panier annoncé par la structure productrice, une liste de produits'],
			],
			'amap\\DistributionHolder' => [
				'message' => [\data\AnonymizeSetting::CLEAR, 'mot libre du producteur aux adhérents quand il annule ou reporte sa livraison'],
			],
			'amap\\Duty' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'intitulé de permanence'],
			],
			'amap\\Membership' => [
				'priceName' => [\data\AnonymizeSetting::KEEP, 'nom du tarif figé à l\'adhésion, un libellé de réglage'],
			],
			'amap\\MembershipPrice' => [
				'name' => [\data\AnonymizeSetting::KEEP, 'nom d\'un tarif de cotisation, un libellé de réglage'],
			],
			'amap\\MembershipRequest' => [
				'priceName' => [\data\AnonymizeSetting::KEEP, 'nom du tarif figé à la demande, un libellé de réglage'],
				'firstName' => [\data\AnonymizeSetting::FAKE, 'prénom d\'un demandeur', 'Prénom'],
				'lastName' => [\data\AnonymizeSetting::FAKE, 'nom d\'un demandeur', 'Nom'],
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse d\'un demandeur'],
				'phone' => [\data\AnonymizeSetting::FAKE_PHONE, 'téléphone d\'un demandeur'],
				'fields' => [\data\AnonymizeSetting::CLEAR, 'réponses libres du demandeur'],
				'contracts' => [\data\AnonymizeSetting::KEEP, 'identifiants des contrats dont la liste d\'attente est demandée'],
				'refusedReason' => [\data\AnonymizeSetting::CLEAR, 'texte libre sur un demandeur'],
				'token' => [\data\AnonymizeSetting::SECRET, 'jeton du lien qui confirme l\'adresse d\'un demandeur'],
			],
			'amap\\Producer' => [
				'description' => [\data\AnonymizeSetting::CLEAR, 'présentation de la structure productrice, qui la nomme'],
				'photo' => [\data\AnonymizeSetting::FAKE_HASH, 'hash d\'un fichier que le stockage sert en public à qui connaît son adresse : l\'empreinte salée en coupe l\'accès, et reste celle de sa ligne de media\\Media', 'amap-producer-photo'],
			],
			'amap\\Subscription' => [
				'canceledReason' => [\data\AnonymizeSetting::CLEAR, 'texte libre sur la résiliation d\'un adhérent'],
				'secondLeftName' => [\data\AnonymizeSetting::CLEAR, 'nom du second adhérent qui a quitté le partage'],
			],
			'amap\\SubscriptionInvitation' => [
				'email' => [\data\AnonymizeSetting::FAKE_EMAIL, 'adresse de la personne invitée par un adhérent'],
				'token' => [\data\AnonymizeSetting::SECRET, 'jeton du lien de l\'invitation'],
			],
			'amap\\SubscriptionRequest' => [
				'refusedReason' => [\data\AnonymizeSetting::CLEAR, 'texte libre du producteur sur la demande d\'un adhérent'],
			],
		];

	}

}
?>
