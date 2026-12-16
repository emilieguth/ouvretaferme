<?php
namespace selling;

class ArchiveLib extends ArchiveCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['from', 'to'];
	}

	public static function create(Archive $e): void {

		$output = self::getCsv($e);
		$csv = \util\CsvLib::toCsv($output);
		$csv = trim($csv);

		$e['csv'] = $csv;
		$e['sha256'] = hash('sha256', $csv);

		Archive::model()->beginTransaction();

			parent::create($e);

			// La signature connecte la base de la structure, où LogLib écrit ensuite
			\securing\SignatureLib::sign($e['structure'], \securing\Signature::SELLING_ARCHIVE, $e['id'], self::getSignatureData($e));

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_SELLING_ARCHIVE, $e);

		Archive::model()->commit();

	}

	/** La clôture de l'exercice produira-t-elle une archive de ventes ? */
	public static function hasForFinancialYear(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['startDate', 'endDate']);

		return self::applyPeriod(Sale::model(), $eStructure, $eFinancialYear['startDate'], $eFinancialYear['endDate'])->exists();

	}

	/**
	 * L'archive que la clôture produit, sur l'exercice entier. Une période sans vente sécurisée n'en a pas :
	 * l'archive ne porterait que ses en-têtes.
	 */
	public static function createForFinancialYear(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): void {

		if(self::hasForFinancialYear($eStructure, $eFinancialYear) === FALSE) {
			return;
		}

		$eArchive = new Archive([
			'structure' => $eStructure,
		]);

		$fw = new \FailWatch();

		$eArchive->build(['from', 'to'], [
			'from' => $eFinancialYear['startDate'],
			'to' => $eFinancialYear['endDate'],
		], new \PropertyList(origin: 'closing'));

		$fw->validate();

		self::create($eArchive);

	}

	/**
	 * Ce que la signature couvre. L'empreinte se recalcule sur le fichier rangé, et non sur la colonne `sha256` :
	 * un fichier modifié avec son empreinte ne passerait pas autrement.
	 */
	public static function getSignatureData(Archive $e): array {

		$e->expects(['from', 'to', 'csv']);

		return [
			'from' => $e['from'],
			'to' => $e['to'],
			'sha256' => hash('sha256', $e['csv']),
		];

	}

	public static function getIntegrity(Archive $e): string {

		// Le contrôle ouvre la base de la structure, dont la migration se décide sur la version
		$e->expects(['structure' => ['version']]);

		return \securing\SignatureControlLib::controlArchive($e['structure'], \securing\Signature::SELLING_ARCHIVE, \securing\LogSetting::EVENT_SELLING_ARCHIVE, $e['id'], self::getSignatureData($e));

	}

	/**
	 * Un constat d'altération se journalise quand l'archive est restituée, jamais quand elle est seulement affichée.
	 * Le journal est celui de la base connectée : la méthode suit getIntegrity(), qui connecte la base de la structure.
	 */
	public static function logIntegrity(Archive $e, string $integrity): void {

		if($integrity === \securing\Signature::ALTERED) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_SELLING_ARCHIVE_INTEGRITY, $e);
		}

	}

	public static function buildZip(Archive $e, string $notice): string {

		// PharData n'écrit qu'un nom en .zip : l'archive prend un nom voisin de celui que tempnam() réserve,
		// et la réservation tient jusqu'à la fin de la requête pour qu'un téléchargement simultané ne le reprenne pas
		$base = tempnam(sys_get_temp_dir(), 'selling-archive');
		$file = $base.'.zip';

		// Le fichier porte les données en clair : il disparaît en fin de requête, même interrompue par le client
		// pendant la lecture ou par une exception pendant l'écriture
		register_shutdown_function(function() use($base, $file) {

			foreach([$base, $file] as $path) {
				if(is_file($path)) {
					unlink($path);
				}
			}

		});

		$umask = umask(0077);

		try {

			$archive = new \PharData($file);
			$archive->startBuffering();
			$archive->addFromString('archive-'.$e['id'].'.csv', $e['csv']);
			$archive->addFromString('notice.txt', $notice);
			$archive->stopBuffering();

			unset($archive);

		} finally {
			umask($umask);
		}

		return $file;

	}

	/**
	 * Les ventes de la période. Une vente entre dans l'archive de la période où elle est sécurisée : prise à sa création,
	 * celle sécurisée après l'archive de sa période n'entrerait dans aucune.
	 */
	private static function applyPeriod(SaleModel $mSale, \structure\Structure $eStructure, string $from, string $to): SaleModel {

		return $mSale
			->whereStructure($eStructure)
			->whereProfile('IN', [Sale::SALE, Sale::SALE_MARKET])
			->whereType(Sale::PRIVATE)
			->whereSecured(TRUE)
			// Les ventes sécurisées avant que securedAt existe n'ont que leur date de création. La date seule se compare
			// aux bornes, sans quoi la fin de période exclut son dernier jour.
			->where(new \Sql('DATE(COALESCE(m1.securedAt, m1.createdAt))'), 'BETWEEN', new \Sql($mSale->format($from).' AND '.$mSale->format($to)));

	}

	public static function getCsv(Archive $e): array {

		$cSale = self::applyPeriod(Sale::model(), $e['structure'], $e['from'], $e['to'])
			->select([
				'id', 'document',
				'invoice' => ['number'],
				'priceIncludingVat', 'priceExcludingVat', 'discountPercent', 'discountValue',
				'preparationStatus', 'paymentStatus',
				'marketDevice' => ['user' => ['firstName', 'lastName']],
				'marketSequence', 'marketSoldAt', 'soldAt', 'createdAt',
				'duplicateOf' => ['document', 'marketParent' => ['document']],
				'pass',
			])
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		$output = new ArchiveUi()->getCsvTransactionHeader();

		$cInvoice = $cSale->getColumnCollection('invoice');

		foreach($cSale as $eSale) {

			$output[] = [
				ArchiveUi::getSaleReference($eSale),
				$eSale['invoice']->notEmpty() ? ArchiveUi::getInvoiceReference($eSale['invoice']) : NULL,
				// Une vente d'appareil se date par son paiement, scellé, et non par l'heure où l'appareil dit l'avoir commencée
				substr($eSale->getSoldAt(), 0, 16),
				\util\TextUi::csvNumber($eSale['priceIncludingVat']),
				\util\TextUi::csvNumber($eSale['priceExcludingVat']),
				\util\TextUi::csvNumber($eSale['discountPercent']),
				SaleUi::getPreparationStatusLabel($eSale),
				$eSale['paymentStatus'] ? SaleUi::p('paymentStatus')->values[$eSale['paymentStatus']] : NULL,
				...self::getCsvTransactionOperation($eSale),
				...self::getCsvTransactionDevice($eSale),
			];

		}

		$cPayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection() + [
				'sale' => ['document'],
				'invoice' => ['number']
			])
			->whereStructure($e['structure'])
			->whereStatus(\payment\Payment::PAID)
			->or(
				fn() => $this->whereSale('IN', $cSale->find(fn($eSale) => $eSale['invoice']->empty())),
				fn() => $this->whereInvoice('IN', $cInvoice),
			)
			->sort(['id' => SORT_ASC])
			->getCollection();


		$output = array_merge($output, new ArchiveUi()->getCsvPaymentHeader());

		foreach($cPayment as $ePayment) {

			$output[] = [
				ArchiveUi::getReference($ePayment),
				$ePayment['method']['name'],
				\util\TextUi::csvNumber($ePayment['amountIncludingVat']),
				$ePayment['paidAt'],
			];

		}

		$cItem = Item::model()
			->select(['sale', 'name', 'number', 'packaging', 'vatRate', 'unitPrice', 'price'])
			->whereIngredientOf(NULL)
			->whereStructure($e['structure'])
			->whereSale('IN', $cSale->getIds())
			->sort(['id' => SORT_ASC])
			->getCollection();

		$output = array_merge($output, new ArchiveUi()->getCsvItemHeader());

		foreach($cItem as $eItem) {

			$output[] = [
				ArchiveUi::getSaleReference($cSale[$eItem['sale']['id']]),
				$eItem['name'],
				$eItem['number'] * ($eItem['packaging'] ?? 1),
				\util\TextUi::csvNumber($eItem['unitPrice']),
				\util\TextUi::csvNumber($eItem['price']),
				\util\TextUi::csvNumber(\util\AmountUi::fromIncluding($eItem['price'], $eItem['vatRate'])),
				\util\TextUi::csvNumber($eItem['vatRate']),
			];

		}

		return array_merge($output, self::getCsvSetAside($e));

	}

	/** Le type d'opération, et pour un avoir, manuel ou de poste, la vente qu'il annule et le marché de celle-ci. */
	private static function getCsvTransactionOperation(Sale $eSale): array {

		if(
			$eSale['priceIncludingVat'] >= 0 or
			$eSale['duplicateOf']->empty()
		) {
			return [ArchiveUi::getOperationSale(), NULL, NULL];
		}

		return [
			ArchiveUi::getOperationCreditNote(),
			ArchiveUi::getSaleReference($eSale['duplicateOf']),
			$eSale['duplicateOf']['marketParent']->empty() ? NULL : ArchiveUi::getSaleReference($eSale['duplicateOf']['marketParent']),
		];

	}

	/**
	 * Ce que le poste de caisse dit de la vente, vide hors poste. Une vente reprise n'a ni numéro ni réception à elle :
	 * c'est sa mise de côté qui les garde, et le numéro est celui du ticket remis au client.
	 */
	private static function getCsvTransactionDevice(Sale $eSale): array {

		if($eSale['marketDevice']->empty()) {
			return [NULL, NULL, NULL, NULL, NULL];
		}

		$eMarketDeviceSetAside = MarketDeviceSetAsideLib::getBySale($eSale);
		$isResumed = $eMarketDeviceSetAside->notEmpty();

		return [
			$eSale['marketDevice']['id'],
			$isResumed ? $eMarketDeviceSetAside['sequence'] : $eSale['marketSequence'],
			$eSale['marketSoldAt'],
			$isResumed ? $eMarketDeviceSetAside['createdAt'] : $eSale['createdAt'],
			self::getCsvUserName($eSale['marketDevice']['user']),
		];

	}

	/** Le nom en clair : `User::getName()` l'encode pour une page, et ce fichier signé se lit hors de toute page. */
	private static function getCsvUserName(\user\User $eUser): string {

		return ($eUser['firstName'] === NULL) ? $eUser['lastName'] : $eUser['firstName'].' '.$eUser['lastName'];

	}

	/**
	 * Toutes les ventes mises de côté reçues pendant la période : elles sont hors des totaux, mais l'appareil les a
	 * émises. Leur contenu ne se montre qu'au gérant, ce que `Archive::canRead()` tient pour le fichier entier.
	 */
	private static function getCsvSetAside(Archive $e): array {

		$mMarketDeviceSetAside = MarketDeviceSetAside::model();

		$cMarketDeviceSetAside = $mMarketDeviceSetAside
			->select(['market', 'marketDevice', 'sequence', 'reason', 'content', 'status', 'sale' => ['document'], 'createdAt'])
			->whereStructure($e['structure'])
			->where(new \Sql('DATE(m1.createdAt)'), 'BETWEEN', new \Sql($mMarketDeviceSetAside->format($e['from']).' AND '.$mMarketDeviceSetAside->format($e['to'])))
			->sort(['id' => SORT_ASC])
			->getCollection();

		$itemIds = [];
		$methodIds = [];

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {

			$content = $eMarketDeviceSetAside['content'];

			if(MarketDeviceSetAsideLib::isHeaderOnly($content) === FALSE) {
				$itemIds = array_merge($itemIds, array_column($content['items'], 'parent'));
				$methodIds = array_merge($methodIds, array_column($content['payments'], 'method'));
			}

		}

		$cItem = Item::model()
			->select(['id', 'sale', 'name', 'vatRate'])
			->whereStructure($e['structure'])
			->whereId('IN', array_unique($itemIds))
			->getCollection(index: 'id');

		$cMethod = \payment\Method::model()
			->select(['id', 'name'])
			->whereStructure($e['structure'])
			->whereId('IN', array_unique($methodIds))
			->getCollection(index: 'id');

		$output = new ArchiveUi()->getCsvSetAsideHeader();

		foreach($cMarketDeviceSetAside as $eMarketDeviceSetAside) {
			$output[] = new ArchiveUi()->getCsvSetAside($eMarketDeviceSetAside, MarketDeviceSetAsideLib::getAmount($eMarketDeviceSetAside['content']), $cItem, $cMethod);
		}

		return $output;

	}

	/**
	 * Une archive sans signature ni journal de création signé date d'avant la signature des archives : elle n'est
	 * plus restituée, la structure en recrée une signée sur la même période. Les lignes restent en base pour le support.
	 */
	public static function getList(\structure\Structure $eStructure): \Collection {

		// Les signatures vivent dans la base de la structure, les archives dans la base commune : deux requêtes
		$references = \securing\SignatureControlLib::getArchivesSigned($eStructure, \securing\Signature::SELLING_ARCHIVE, \securing\LogSetting::EVENT_SELLING_ARCHIVE);

		return Archive::model()
			->select(Archive::getSelection())
			->whereStructure($eStructure)
			->whereId('IN', $references)
			->sort([
				'id' => SORT_DESC
			])
			->getCollection();

	}

}
?>
