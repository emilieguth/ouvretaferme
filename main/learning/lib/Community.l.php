<?php
namespace learning;

/**
 * Les réglages que la formation demande au réseau, rangés sur `structure\Community` avec ceux des
 * relevés de prix, et écrits sur le modèle de `quotation\CommunityLib::updateSettings()`.
 */
class CommunityLib {

	use \Notifiable;

	/**
	 * L'inscription à une date, puis à une formation en ligne, est-elle acquise tout de suite, ou
	 * attend-elle que le réseau la confirme ? Ne vaut que pour les inscriptions suivantes : les
	 * demandes en cours restent à confirmer, et le réseau les confirme une à une depuis leur liste.
	 * Une place libérée va-t-elle d'office aux personnes en attente (`DateEnrollmentLib::cancel()`) ?
	 * Les e-mails aux inscrits disent-ils à qui écrire (`DateEnrollmentUi::getContact()`) ?
	 */
	public static function updateEnrollment(\structure\Structure $eStructureCommunity, array $input): void {

		$eCommunity = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$fw = new \FailWatch();

		// La liste est explicite : une colonne absente d'ici n'est jamais construite, et le
		// panneau n'en poste pas d'autre.
		$properties = ['learningConfirm', 'learningAccount', 'learningOnlineConfirm', 'learningConditions', 'learningAdvanceWaiting', 'learningMailContact'];

		// Hors TVA, la vente d'une place n'en porte aucune (`selling\SaleLib::fillVat()`) : le taux ne
		// se règle pas. Il se lit sur la grille du pays de la structure, que la ligne ne désigne que
		// par son identifiant.
		if($eStructureCommunity->hasVat()) {
			$properties[] = 'learningVat';
			$eCommunity['structure'] = $eStructureCommunity;
		}

		$eCommunity->build($properties, $input);

		$fw->validate();

		\structure\CommunityLib::update($eCommunity, $properties);

	}

	/**
	 * Le texte que le réseau place en tête du questionnaire de satisfaction de ses dates. Il ne vaut
	 * que pour les envois suivants : une date déjà questionnée garde le sien (`Date::surveyIntro`).
	 */
	public static function updateSurveyIntro(\structure\Structure $eStructureCommunity, array $input): void {

		$eCommunity = \structure\CommunityLib::getByStructure($eStructureCommunity);

		$fw = new \FailWatch();

		$eCommunity->build(['learningSurveyIntro'], $input);

		$fw->validate();

		\structure\CommunityLib::update($eCommunity, ['learningSurveyIntro']);

	}

	/**
	 * Le réseau encaisse en ligne ce que ses inscrits paient sur une date : sa propre connexion Stripe
	 * le peut. Le paiement vit dans `payment`, que l'export public retire : sans lui, aucune place ne
	 * se paie en ligne, et une place due se règle auprès de l'équipe.
	 */
	public static function acceptOnlinePayment(\structure\Structure $eStructureCommunity): bool {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return \payment\DateEnrollmentSaleLib::acceptOnlinePayment($eStructureCommunity);

	}

	/**
	 * Le réseau a relié son compte Stripe, que Stripe l'autorise ou non à encaisser : un compte relié
	 * qui n'encaisse pas attend que le réseau finisse son dossier chez Stripe.
	 */
	public static function isOnlinePaymentLinked(\structure\Structure $eStructureCommunity): bool {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return \payment\DateEnrollmentSaleLib::isOnlinePaymentLinked($eStructureCommunity);

	}

	/**
	 * L'état de la connexion Stripe du réseau, posé sur la formation pour le choix du paiement du
	 * stagiaire (`CourseUi::getOfferField()`) : `onlinePayment` quand elle encaisse, `onlinePaymentLinked`
	 * quand elle est reliée.
	 */
	public static function fillOnlinePayment(Course $eCourse): void {

		$eCourse['onlinePayment'] = self::acceptOnlinePayment($eCourse['community']);
		$eCourse['onlinePaymentLinked'] = ($eCourse['onlinePayment'] or self::isOnlinePaymentLinked($eCourse['community']));

	}

	/**
	 * L'adresse où la personne paie sa place, créée ou reprise, ou NULL quand rien ne peut l'encaisser.
	 * `$redirectUrl` est la page où Stripe la ramène, NULL pour la page de reçu du paiement.
	 */
	public static function getPaymentUrl(DateEnrollment $eDateEnrollment, ?string $redirectUrl): ?string {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return NULL;
		}

		return \payment\DateEnrollmentSaleLib::getPaymentUrl($eDateEnrollment, $redirectUrl);

	}

	/**
	 * Le lien de paiement de la ligne ne se paie plus. Sur une ligne qui part payer (`PAYING`),
	 * `$delete` efface aussi ses ventes non payées et le client créé pour elles.
	 */
	public static function cancelPayment(DateEnrollment $eDateEnrollment, bool $delete = FALSE): void {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return;
		}

		\payment\DateEnrollmentSaleLib::cancelPayment($eDateEnrollment, $delete);

	}

	/**
	 * Une vente de la ligne porte un paiement : la ligne ne s'efface plus avec elle.
	 */
	public static function hasPaidSale(DateEnrollment $eDateEnrollment): bool {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return FALSE;
		}

		return \payment\DateEnrollmentSaleLib::hasPaidSale($eDateEnrollment);

	}

	/**
	 * Pose `paidSale` sur chaque ligne, `hasPaidSale()` lu pour toute une liste : la roue d'une ligne
	 * qu'une vente payée retient ne propose pas un geste que la page refuserait. Pose aussi
	 * `paymentReceived`, la somme reçue par ces ventes, que lit une place à vérifier
	 * (`DateEnrollment::isPaymentUnmatched()`).
	 */
	public static function fillPaidSale(\Collection $cDateEnrollment): void {

		$cDateEnrollment->setColumn('paidSale', FALSE);
		$cDateEnrollment->setColumn('paymentReceived', 0.0);

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return;
		}

		\payment\DateEnrollmentSaleLib::fillPaidSale($cDateEnrollment);

	}

	/**
	 * Pose sur chaque ligne ce que le paiement en ligne a rendu ou perdu de son règlement
	 * (`DateEnrollment::isRefunded()`, `isRefundedInPart()`) : le montant (`refunded`), le jour
	 * (`refundedAt`) et si une contestation perdue en fait partie (`disputeLost`). 0, NULL et FALSE
	 * sans paiement en ligne, ou sans rien de rendu.
	 */
	public static function fillRefunded(\Collection $cDateEnrollment): void {

		$cDateEnrollment->setColumn('refunded', 0.0);
		$cDateEnrollment->setColumn('refundedAt', NULL);
		$cDateEnrollment->setColumn('disputeLost', FALSE);

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return;
		}

		\payment\DateEnrollmentSaleLib::fillRefunded($cDateEnrollment);

	}

	/**
	 * Au rattachement d'une ligne à un compte, les ventes de la ligne écartée passent sur la ligne
	 * gardée avant qu'elle ne parte.
	 */
	public static function moveEnrollment(DateEnrollment $eDateEnrollmentFrom, DateEnrollment $eDateEnrollmentTo): void {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return;
		}

		\payment\DateEnrollmentSaleLib::moveEnrollment($eDateEnrollmentFrom, $eDateEnrollmentTo);

	}

	/**
	 * Le titre et le texte qu'un réseau a écrits pour un e-mail, ou rien : sans le package qui les
	 * porte, ou pour une formation de l'équipe, l'e-mail reste celui du code.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	public static function getMailTemplate(\structure\Structure $eStructure, string $type): array {

		if(
			$eStructure->empty() or
			\structure\StructureSetting::hasMailPackage() === FALSE
		) {
			return [NULL, NULL];
		}

		return self::notify('getMailTemplate', $eStructure, $type)[0];

	}

}
?>
