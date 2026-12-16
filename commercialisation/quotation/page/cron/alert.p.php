<?php
/**
 * Envoie les prix du moment aux structures qui les ont demandés.
 *
 * Le 1er du mois, et non un jour quelconque : le document porte le mois **clos**,
 * qui n'existe pas avant. Passé au petit matin, plus d'une heure après l'arrêté —
 * un envoi d'e-mails n'a pas à retarder les calculs de la nuit.
 *
 * Les destinataires se lisent **avant** le document, et non l'inverse : sa
 * construction lance un navigateur sans tête, et une heure sans destinataire n'a
 * aucune raison de la payer.
 *
 * Le document est construit une fois pour tout le monde : il ne dépend d'aucune
 * ferme. S'il manque — ou s'il n'a aucun prix à montrer —, personne n'est écrit :
 * un e-mail qui annonce une pièce jointe vide ne vaut pas mieux qu'un e-mail non
 * parti, et le mois suivant rattrapera les destinataires puisque leur date de
 * dernier envoi n'aura pas bougé.
 */
new Page()
	->cron('index', function($data) {

		\quotation\NotificationLib::emitPrices();

		$cConfiguration = \quotation\AlertLib::getRecipients(\Clock::date());

		if($cConfiguration->empty()) {
			return;
		}

		$date = \quotation\PdfLib::getClosedDate();
		$pdf = \quotation\PdfLib::buildNational($date);

		if($pdf === NULL) {
			throw new Exception('Quotation: no monthly document to send for '.$date);
		}

		foreach($cConfiguration as $eConfiguration) {
			\quotation\AlertLib::send($eConfiguration, $date, $pdf);
		}

	}, interval: '30 6 1 * *');
?>
