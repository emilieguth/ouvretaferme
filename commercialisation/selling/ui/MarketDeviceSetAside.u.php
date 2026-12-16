<?php
namespace selling;

class MarketDeviceSetAsideUi {

	/**
	 * Pourquoi la vente ne se reprend pas, quand le gérant ouvre sa roue. Une carte déjà comptée dans une autre vente
	 * du poste le dit d'abord, quel que soit le motif : c'est elle que le gérant doit retrouver. Une carte que SumUp ne
	 * rendra jamais vient ensuite : la vente ne se reprendrait pas davantage sur un marché qui vend. Le motif d'une vente
	 * qui se reprendrait sur un marché qui vend ne se cite pas : c'est le marché qui l'en empêche.
	 */
	public static function getResumeRefused(MarketDeviceSetAside $eMarketDeviceSetAside): string {

		if($eMarketDeviceSetAside['eSaleTaken']->notEmpty()) {
			return s("Sa carte est déjà comptée dans la vente de {time} de ce poste.", ['time' => \util\DateUi::numeric($eMarketDeviceSetAside['eSaleTaken']['soldAt'], \util\DateUi::TIME_HOUR_MINUTE)]);
		}

		if($eMarketDeviceSetAside['checkoutLost']) {
			return s("SumUp n'a pas enregistré la demande de paiement de cette vente, et ne pourra donc jamais dire si sa carte est passée.");
		}

		if(
			$eMarketDeviceSetAside['reason'] === MarketDeviceSetAside::CORRECTION_REFUSED and
			$eMarketDeviceSetAside->isReplacement()
		) {
			return s("Cette vente remplace une vente corrigée dont la correction n'est pas entrée dans le marché. Vérifiez la vente d'origine, puis laissez cette vente hors du marché.");
		}

		if($eMarketDeviceSetAside->isDeclaredWithoutPayment()) {
			return s("Une vente sans règlement ne peut pas être ajoutée au marché.");
		}

		if($eMarketDeviceSetAside->isDeclaredTotalMismatch()) {
			return s("Les règlements de cette vente ne font pas le total que le vendeur a vu. Encaissez la vente autrement, puis laissez-la hors du marché.");
		}

		if($eMarketDeviceSetAside->isDeclaredWithWallet()) {
			return s("Cette vente est réglée par la cagnotte du client, qui n'a pas été débitée. Encaissez la vente autrement, puis laissez-la hors du marché.");
		}

		return match($eMarketDeviceSetAside['reason']) {
			MarketDeviceSetAside::AFTER_CLOSE, MarketDeviceSetAside::SERVICE_RETURNED, MarketDeviceSetAside::SEQUENCE_REUSED, MarketDeviceSetAside::CARD_UNREADABLE, MarketDeviceSetAside::SECRET_MISSING, MarketDeviceSetAside::SERVICE_UNANSWERED => ($eMarketDeviceSetAside['market']['preparationStatus'] === Sale::CANCELED) ?
				s("Ce marché est annulé, la vente ne peut plus y entrer.") :
				s("Ce marché est clôturé, la vente ne peut plus y entrer."),
			// Refusée, la vente l'a été le plus souvent sur un marché qui ne vendait pas encore : la reprise attend qu'il
			// vende. Un marché qui vend n'arrive pas ici, puisque c'est lui qui permet la reprise (acceptResume())
			MarketDeviceSetAside::REFUSED => match($eMarketDeviceSetAside['market']['preparationStatus']) {
				Sale::DRAFT, Sale::CONFIRMED => s("Ce marché n'est pas encore ouvert à la vente. Ajoutez-y la vente une fois qu'il l'est."),
				Sale::CANCELED => s("Ce marché est annulé, la vente ne peut plus y entrer."),
				Sale::DELIVERED => s("Ce marché est clôturé, la vente ne peut plus y entrer.")
			},
			MarketDeviceSetAside::SEAL_INVALID => s("Une vente dont la signature est invalide ne peut pas être ajoutée au marché."),
			MarketDeviceSetAside::MISMATCH => s("Une vente dont le total diffère du détail ne peut pas être ajoutée au marché."),
			MarketDeviceSetAside::ITEM_UNKNOWN => s("Une vente qui porte un article inconnu ne peut pas être ajoutée au marché."),
			MarketDeviceSetAside::METHOD_DELETED => s("Une vente réglée par un moyen de paiement supprimé ne peut pas être ajoutée au marché."),
			MarketDeviceSetAside::CARD_UNPAID => s("Le TPE n'a pas encaissé la carte de cette vente."),
			MarketDeviceSetAside::CORRECTION_REFUSED => s("Cette correction n'est pas entrée dans le marché. Vérifiez la vente d'origine, puis laissez cette correction hors du marché."),
			MarketDeviceSetAside::WALLET_REFUSED => s("La cagnotte du client n'a pas été débitée. Encaissez la vente autrement, puis laissez-la hors du marché."),
			MarketDeviceSetAside::UNSEALED_DONE => s("Le téléphone avait déclaré cette vente sans poste, et elle a déjà été ajoutée au marché ou laissée en dehors. L'ajouter de nouveau la compterait deux fois.")
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = MarketDeviceSetAside::model()->describer($property, [
			'reason' => s("Motif"),
		]);

		switch($property) {

			case 'reason' :
				$d->values = [
					MarketDeviceSetAside::AFTER_CLOSE => s("Reçue après la clôture"),
					MarketDeviceSetAside::SERVICE_RETURNED => s("Reçue après la fermeture du poste"),
					MarketDeviceSetAside::SEQUENCE_REUSED => s("Numéro de vente déjà reçu"),
					MarketDeviceSetAside::SEAL_INVALID => s("Signature de l'appareil invalide"),
					MarketDeviceSetAside::MISMATCH => s("Total différent du détail"),
					MarketDeviceSetAside::ITEM_UNKNOWN => s("Article inconnu"),
					MarketDeviceSetAside::METHOD_DELETED => s("Moyen de paiement supprimé"),
					MarketDeviceSetAside::REFUSED => s("Refusée, mise de côté par le vendeur"),
					MarketDeviceSetAside::CARD_UNPAID => s("Carte non encaissée au TPE"),
					MarketDeviceSetAside::CORRECTION_REFUSED => s("Correction refusée"),
					MarketDeviceSetAside::CARD_UNREADABLE => s("SumUp n'a pas répondu"),
					MarketDeviceSetAside::WALLET_REFUSED => s("Cagnotte non débitée"),
					MarketDeviceSetAside::SECRET_MISSING => s("Le téléphone ne reconnait plus son poste de caisse"),
					MarketDeviceSetAside::SERVICE_UNANSWERED => s("Ouverture du poste jamais reçue"),
					MarketDeviceSetAside::UNSEALED_DONE => s("Déjà ajoutée ou laissée hors du marché"),
				];
				break;

			case 'status' :
				$d->values = [
					MarketDeviceSetAside::WAITING => s("En attente"),
					MarketDeviceSetAside::RESUMED => s("Ajoutée au marché"),
					MarketDeviceSetAside::DISMISSED => s("Laissée hors du marché"),
				];
				break;

		}

		return $d;

	}

}
?>
