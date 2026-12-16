<?php
namespace invoicing;

/**
 * Ce que la facturation électronique apporte à l'accueil d'une structure : les dernières factures
 * reçues.
 *
 * Un bloc `heavy` : les factures vivent dans la base de la structure, que `/`
 * ne branche pas. Le contrat de la paire est écrit dans `base/dashboard/CLAUDE.md` et tenu par
 * `base/dashboard/test/DashboardBlockSentinel.t.php`. Il suit l'écran des factures, ouvert à
 * l'observateur, et n'existent qu'avec une plateforme agréée (`hasPdp`), sans laquelle cet écran
 * renvoie vers l'inscription.
 */
class DashboardLib {

	/** Les factures montrées dans la carte. */
	const int MAX_ITEMS = 5;

	/**
	 * Le cache est court parce que personne ne l'efface : une facture reçue n'arrive sur l'accueil
	 * qu'à son expiration (`base/dashboard/CLAUDE.md`, « Ce qui n'est pas encore écrit »).
	 */
	const int CACHE = 300;

	public static function getBlocks(): array {

		return [
			'invoicing-received' => [
				'section' => 'accounting',
				'feature' => 'hasPdp',
				'right' => 'canObserveAccounting',
				'accept' => ['acceptInvoicing'],
				'cost' => \dashboard\DashboardSetting::HEAVY,
				'cache' => self::CACHE,
				'max' => self::MAX_ITEMS
			]
		];

	}

	public static function getContributions(): array {
		return [];
	}

	public static function load(string $name, \structure\Structure $eStructure, ?string $focus = NULL): ?array {

		\structure\StructureLib::connectDatabase($eStructure);

		return match($name) {
			'invoicing-received' => self::getReceived()
		};

	}

	public static function getUrl(string $name, \structure\Structure $eStructure, ?array $data): string {

		return match($name) {
			'invoicing-received' => \structure\StructureUi::urlInvoicingBuy($eStructure)
		};

	}

	/**
	 * Les dernières factures reçues, dans l'ordre de l'écran des achats (`InvoicingLib::getAll()`) :
	 * le sens est le rôle commercial de la structure et non la colonne `direction`, une
	 * autofacturation inversant les deux, et une facture dont l'adresse n'est pas synchronisée ne
	 * paraît pas.
	 */
	private static function getReceived(): ?array {

		InvoicingLib::applyDirection(Invoicing::IN);

		$cInvoicing = Invoicing::model()
			->select([
				'direction', 'type', 'number', 'date', 'priceIncludingVat', 'pdpStatus',
				'buyer' => ['name'],
				'seller' => ['name']
			])
			->whereVisible(TRUE)
			->sort(['createdAt' => SORT_DESC, 'partnerId' => SORT_DESC])
			->getCollection(0, self::MAX_ITEMS);

		if($cInvoicing->empty()) {
			return NULL;
		}

		$invoices = [];

		foreach($cInvoicing as $eInvoicing) {

			$invoices[] = [
				'supplier' => self::getCounterpartName($eInvoicing),
				'number' => $eInvoicing['number'],
				'date' => $eInvoicing['date'],
				'amount' => (float)$eInvoicing['priceIncludingVat'],
				'status' => $eInvoicing['pdpStatus']
			];

		}

		return [
			'invoices' => $invoices
		];

	}

	/**
	 * Le tiers en face de la structure, comme l'écran des factures le choisit
	 * (`InvoicingUi::getThirdPartyCounterpart()`). `buyer` et `seller` sont nullables : une facture
	 * sans tiers en face se montre à son seul numéro.
	 */
	private static function getCounterpartName(Invoicing $eInvoicing): ?string {

		$eThirdParty = $eInvoicing->isSeller() ? $eInvoicing['buyer'] : $eInvoicing['seller'];

		return $eThirdParty->empty() ? NULL : $eThirdParty['name'];

	}

}
?>
