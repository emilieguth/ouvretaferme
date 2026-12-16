<?php
namespace invoicing;

class DevObserverLib {

	public static function integrity(): \Generator {

		$cStructure = \structure\Feature::model()
			->select(['structure' => ['id', 'version']])
			->whereHasPdp(TRUE)
			->getCollection()
			->getColumnCollection('structure');

		foreach($cStructure as $eStructure) {

			yield self::getAbandonnedWarnings($eStructure);
			yield self::getPartiallyApproved($eStructure);
			yield self::getMultiSellers($eStructure);
			yield self::getVatAlreadyCollected($eStructure);
			yield self::getFactored($eStructure);
			yield self::getSubcontracting($eStructure);
			yield self::getSelfBilled($eStructure);
			yield self::getPartlyPaidByThirdParty($eStructure);

		}

	}

	/**
	 * Les contrôles qui suivent signalent, sur le modèle de getMultiSellers(), la première facture reçue par une
	 * structure pour un cas d'usage de la norme qu'OTF ne traite pas en entier : ils servent à savoir si le
	 * cas arrive, et le numéro est celui du dossier de spécifications externes de la DGFiP, cas d'usage
	 * v2.4. Seules les factures reçues comptent : une facture émise sort d'OTF, qui sait ce qu'il y écrit.
	 *
	 * Du cas n°30, l'alerte cherche à savoir si des factures B7 ou S7 arrivent avec un reste à payer (BT-115).
	 * Aucun des textes lus ne dit si l'e-reporting qui les précède vaut exigibilité de la part encore impayée : la
	 * taxe d'une livraison de biens est exigible à la livraison (CGI, art. 269, 2, a), celle d'une prestation à
	 * l'encaissement (art. 269, 2, c), comme celle des ventes de biens d'un vendeur au régime simplifié agricole
	 * (art. 298 bis, I, 2°), et la déduction naît de l'exigibilité (art. 271, I, 2). La question ne se pose
	 * pour une B7 que chez ce vendeur, mais l'alerte ne fait que compter : elle les compte toutes, sans lire le
	 * régime du fournisseur (choix du 2026-12-13). La règle de déduction reste celle de
	 * `\vat\DeclarationPurchaseLib::getRightByRule()`. Une facture soldée n'est pas comptée, elle est lue comme
	 * payée (`Invoicing::isPrepaid()`).
	 */
	public static function getVatAlreadyCollected(\structure\Structure $eStructure): ?array {

		return self::getFirstOfUseCase(
			$eStructure,
			fn() => '(JSON_UNQUOTE(JSON_EXTRACT('.Invoicing::model()->field('raw').', \'$.process_control.business_process_type\')) IN (\'B7\', \'S7\') AND '.Invoicing::model()->field('amountDueForPayment').' > 0)',
			'à TVA déjà collectée qui laissent un reste à payer',
			'n°30'
		);

	}

	/**
	 * Le rôle DL (affactureur) est le seul qui dise l'affacturage : la règle G7.01 de XP Z12-012 ne donne
	 * à PE que « Bénéficiaire (Payee) », et le cas n°8 du dossier range aussi sous le bénéficiaire un tiers
	 * qui centralise la trésorerie, que ce contrôle ne cherche pas.
	 */
	public static function getFactored(\structure\Structure $eStructure): ?array {

		return self::getFirstOfUseCase(
			$eStructure,
			fn() => '('.Invoicing::model()->field('type').' IN (393, 396, 472, 473, 501, 502) OR JSON_UNQUOTE(JSON_EXTRACT('.Invoicing::model()->field('raw').', \'$.payee.role_code\')) = \'DL\')',
			'affacturées',
			'n°8 à 10'
		);

	}

	public static function getSubcontracting(\structure\Structure $eStructure): ?array {

		return self::getFirstOfUseCase(
			$eStructure,
			fn() => 'JSON_UNQUOTE(JSON_EXTRACT('.Invoicing::model()->field('raw').', \'$.process_control.business_process_type\')) IN (\'S3\', \'S5\', \'S6\')',
			'de sous-traitance ou de co-traitance',
			'n°13 et 14'
		);

	}

	public static function getSelfBilled(\structure\Structure $eStructure): ?array {

		return self::getFirstOfUseCase(
			$eStructure,
			fn() => Invoicing::model()->field('type').' IN ('.implode(', ', InvoicingSetting::SELF_BILLED_TYPE_CODES).')',
			'auto-facturées par le client',
			'n°19b'
		);

	}

	/**
	 * Seule la note PAI, que le dossier impose au fournisseur, dit la part d'un tiers. Un montant déjà payé
	 * partiel sans facture d'acompte citée ne suffit pas : un acompte réglé sans facture d'acompte
	 * référencée a la même forme.
	 */
	public static function getPartlyPaidByThirdParty(\structure\Structure $eStructure): ?array {

		return self::getFirstOfUseCase(
			$eStructure,
			fn() => 'JSON_CONTAINS(JSON_EXTRACT('.Invoicing::model()->field('raw').', \'$.notes[*].subject_code\'), \'"PAI"\')',
			'payées en partie par un tiers',
			'n°4'
		);

	}

	/**
	 * Une structure n'est signalée qu'à sa première facture du cas : posée dans les 24 dernières heures,
	 * sans aucune avant. Le même filtre de sens vaut pour les deux requêtes, pour que « avant » compte
	 * les mêmes factures que « dans les 24 heures ».
	 * createdAt est la date de pose chez la plateforme, que la synchronisation recopie, et non celle de
	 * l'arrivée dans OTF. Une première facture que le premier passage suivant sa pose ne trouve pas encore
	 * n'est donc jamais signalée, et sa structure plus jamais, puisque chaque facture suivante en trouve une
	 * plus ancienne : posée entre minuit et le passage de la nuit, d'abord illisible puis lue plus tard,
	 * ou du jour d'une nuit sans passage.
	 */
	private static function getFirstOfUseCase(\structure\Structure $eStructure, \Closure $useCase, string $invoices, string $number, bool $receivedOnly = TRUE): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		$nInvoicing = Invoicing::model()
			->whereDirection(Invoicing::IN, if: $receivedOnly)
			->where($useCase)
			->where('createdAt > NOW() - INTERVAL 1 DAY')
			->count();

		if($nInvoicing === 0) {
			return NULL;
		}

		$hasOlder = Invoicing::model()
			->whereDirection(Invoicing::IN, if: $receivedOnly)
			->where($useCase)
			->where('createdAt <= NOW() - INTERVAL 1 DAY')
			->exists();

		if($hasOlder) {
			return NULL;
		}

		return [
			'Structure #'.$eStructure['id'].' a reçu ses premières factures '.$invoices.' (cas d\'usage '.$number.') sur les dernières 24 h ('.$nInvoicing.'), sans aucune avant. Une structure qui en a déjà reçu n\'est plus signalée.',
			[]
		];

	}

	/**
	 * On regarde s'il y a des événements abandonnés
	 */
	public static function getAbandonnedWarnings(\structure\Structure $eStructure): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		$nOutgoingEvent = OutgoingEvent::model()
			->whereStatus(OutgoingEvent::ABANDONED)
			->count();

		if($nOutgoingEvent > 0) {
			return [
				'Structure #'.$eStructure['id'].' a des événements invoicing abandonnés ('.$nOutgoingEvent.').',
				[]
			];
		} else {
			return NULL;
		}

	}

	/**
	 * On regarde s'il y a des événements "STATUS_APPROVED_PARTIALLY"
	 */
	public static function getPartiallyApproved(\structure\Structure $eStructure): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		$nEvent = Event::model()
			->whereStatusCode(InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->count();

		if($nEvent > 0) {
			return [
				'Structure #'.$eStructure['id'].' a des événements "approuvé partiellement" ('.$nEvent.').',
				[]
			];
		} else {
			return NULL;
		}

	}

	/**
	 * On regarde si une structure a reçu sa première facture multi-vendeurs (B8, S8 ou M8) dans les
	 * 24 dernières heures : le contrôle quotidien sert à savoir si le cas est traité, une structure qui en
	 * a déjà reçu avant ces 24 heures n'est donc plus signalée (choix du 2026-12-12), et une facture
	 * n'est signalée qu'une fois (choix du 2026-12-09).
	 * À la différence des autres cas d'usage, les factures émises comptent aussi : le contrôle les compte
	 * depuis sa pose, et le partage de l'assistant commun ne devait pas changer ce qu'il signale.
	 */
	public static function getMultiSellers(\structure\Structure $eStructure): ?array {

		return self::getFirstOfUseCase(
			$eStructure,
			fn() => 'JSON_UNQUOTE(JSON_EXTRACT('.Invoicing::model()->field('raw').', \'$.process_control.business_process_type\')) IN (\'B8\', \'S8\', \'M8\')',
			'multi-vendeurs',
			'n°39',
			receivedOnly: FALSE
		);

	}

}
?>
