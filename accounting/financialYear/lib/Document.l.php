<?php
namespace financialYear;

Class DocumentLib extends DocumentCrud {

	//---- BILANS
	const CLOSING_PROVISIONAL = 'closing-provisional';
	const OPENING = 'opening';
	const OPENING_DETAILED = 'opening-detailed';
	const OPENING_PROVISIONAL = 'opening-provisional';
	const CLOSING = 'closing';
	const CLOSING_DETAILED = 'closing-detailed';

	//---- DOC COMPTABLES
	const SIG = 'sig';
	const INCOME_STATEMENT = 'income-statement';
	const INCOME_STATEMENT_DETAILED = 'income-statement-detailed';
	const ANCILLARY_RESULT = 'ancillary-result';
	// Le dossier de gestion reprend le calcul de son écran à chaque téléchargement : jamais enregistré
	const MANAGEMENT_FILE = 'management-file';

	//---- IMMOS
	const ASSET_AMORTIZATION = 'asset-amortization';
	const ASSET_ACQUISITION = 'asset-acquisition';
	// La simulation des amortissements se recalcule à chaque ouverture : jamais enregistrée
	const ASSET_PROJECTION = 'asset-projection';

	//---- BALANCES
	const BALANCE = 'balance';
	const BALANCE_DETAILED = 'balance-detailed';

	//---- GRAND LIVRE
	const BOOK = 'book';

	//---- COMPTES DE TIERS : la lecture ouverte à l'écran, côté et filtres compris, jamais enregistrée
	const THIRD_PARTY = 'third-party';

	//---- ÉDITIONS DU MICRO, une par année civile : income-book-2025
	const INCOME_BOOK = 'income-book';
	const PURCHASE_BOOK = 'purchase-book';
	const YEARLY = [self::INCOME_BOOK, self::PURCHASE_BOOK];

	//---- JOURNAUX : TVA achat / vente, par journal
	//---- TVA : Cerfa, Dde de remboursement

	const GENERATE = 'financialYear.document';

	public static function getTypes(): array {

		return [
			self::CLOSING_PROVISIONAL,
			self::OPENING, self::OPENING_DETAILED, self::OPENING_PROVISIONAL,
			self::CLOSING, self::CLOSING_DETAILED,
			self::SIG,
			self::INCOME_STATEMENT, self::INCOME_STATEMENT_DETAILED,
			self::ANCILLARY_RESULT,
			self::MANAGEMENT_FILE,
			self::ASSET_AMORTIZATION, self:: ASSET_ACQUISITION, self::ASSET_PROJECTION,
			self::BALANCE, self::BALANCE_DETAILED,
			self::BOOK,
			self::THIRD_PARTY,
		];

	}

	public static function cleanBilanCache(FinancialYear $eFinancialYear): void {

		\Cache::redis()->set(self::getBilanCacheKey($eFinancialYear), [], 86400);

	}

	public static function getBilanCacheKey(FinancialYear $eFinancialYear): string {

		return \structure\Structure::getConnected()['id'].'-financial-year-bilans-'.$eFinancialYear['id'];

	}

	public static function getAvailableBilans(FinancialYear $eFinancialYear): array {

		$key = self::getBilanCacheKey($eFinancialYear);

		$bilans = \Cache::redis()->get($key);

		if(empty($bilans) === FALSE) {
			return $bilans;
		}

		$bilans = self::computeBilans($eFinancialYear);
		\Cache::redis()->set($key, $bilans, 86400);

		return $bilans;

	}

	private static function computeBilans(FinancialYear $eFinancialYear): array {

		$documents = [];

		$hasOpening = FinancialYearLib::hasOpeningOperations($eFinancialYear);
		$hasPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear)->notEmpty();
		$openingIsProvisional = ($hasOpening === FALSE and $hasPrevious);

		if($eFinancialYear->hasOpeningBalance() or $hasOpening) {

			$documents[] = self::OPENING;
			$documents[] = self::OPENING_DETAILED;

		} else if($hasPrevious) {

			$documents[] = self::OPENING_PROVISIONAL;

		} // else : 1er exercice sans à nouveau => pas de bilan d'ouverture possible

		if($eFinancialYear->isClosed()) {

			$documents[] = self::CLOSING;
			$documents[] = self::CLOSING_DETAILED;

		} else if($openingIsProvisional === FALSE) {

			// On ne propose le bilan provisoire de clôture que si le bilan d'ouverture est définitif
			$documents[] = self::CLOSING_PROVISIONAL;

		}

		return $documents;

	}

	public static function resolveBilanType(FinancialYear $eFinancialYear, ?string $balanceType, bool $isDetailed): string {

		if($balanceType === self::OPENING_PROVISIONAL) {
			return self::OPENING_PROVISIONAL;
		}

		if($balanceType === self::OPENING) {
			return $isDetailed ? self::OPENING_DETAILED : self::OPENING;
		}

		if($eFinancialYear->isClosed()) {
			return $isDetailed ? self::CLOSING_DETAILED : self::CLOSING;
		}

		// Par défaut la clôture provisoire — sauf si elle n'est pas proposée
		// et dans ce cas : ouverture provisoire.
		if(in_array(self::CLOSING_PROVISIONAL, self::getAvailableBilans($eFinancialYear), TRUE) === FALSE) {
			return self::OPENING_PROVISIONAL;
		}

		return self::CLOSING_PROVISIONAL;
	}

	/**
	 * Un document que l'exercice ne propose pas, sans rien lire de sa comptabilité. La page de
	 * téléchargement, la route de l'API et la liste de ses adresses s'en tiennent toutes trois là.
	 */
	public static function acceptType(FinancialYear $eFinancialYear, string $type): bool {

		return match($type) {
			self::ANCILLARY_RESULT => $eFinancialYear->acceptAncillaryResult(),
			// Un exercice rouvert n'a plus de dossier (R3)
			self::MANAGEMENT_FILE => $eFinancialYear->acceptManagementFile(),
			// Les états de la partie double : le livre des recettes ne tient ni balance, ni grand livre, ni bilan, ni compte de résultat
			self::BALANCE, self::BALANCE_DETAILED, self::BOOK,
			self::SIG, self::INCOME_STATEMENT, self::INCOME_STATEMENT_DETAILED,
			self::OPENING, self::OPENING_DETAILED, self::OPENING_PROVISIONAL,
			self::CLOSING, self::CLOSING_DETAILED, self::CLOSING_PROVISIONAL => ($eFinancialYear->isCashReceipts() === FALSE),
			default => TRUE
		};

	}

	/**
	 * Un document que l'exercice propose mais qui n'aurait rien à montrer, ce que seule la lecture de
	 * sa comptabilité dit.
	 */
	public static function hasContent(FinancialYear $eFinancialYear, string $type): bool {

		$year = Document::getYear($type);

		if($year !== NULL) {

			$years = match(Document::getKind($type)) {
				self::INCOME_BOOK => \journal\IncomeBookLib::getYearsByFinancialYear($eFinancialYear),
				self::PURCHASE_BOOK => \journal\PurchaseBookLib::getYearsByFinancialYear($eFinancialYear),
			};

			return in_array($year, $years, TRUE);

		}

		if($type === self::ANCILLARY_RESULT) {
			return \overview\AncillaryResultLib::hasContent($eFinancialYear);
		}

		// Comme l'écran : rien à simuler, ou un exercice antérieur à la reprise des fiches, dont la
		// colonne de l'exercice serait vide
		if($type === self::ASSET_PROJECTION) {

			$projection = \asset\AmortizationLib::getProjection($eFinancialYear, \asset\AmortizationLib::PROJECTION_FINANCIAL_YEARS, $eFinancialYear['endDate']);

			return ($projection['accounts'] !== [] and $projection['isBeforeResume'] === FALSE);

		}

		return TRUE;

	}

	public static function getDocument(FinancialYear $eFinancialYear, string $type): Document {

		if(Document::isType($type) === FALSE) {
			return new Document();
		}

		if($eFinancialYear['cDocument']->empty()) {
			return new Document();
		}

		$cDocument = $eFinancialYear['cDocument']->find(fn($eDocument) => $eDocument['type'] === $type);
		if($cDocument->empty()) {
			return new Document();
		}

		return $cDocument->first();

	}

	public static function canGenerate(FinancialYear $eFinancialYear, string $type): bool {

		if(Document::isType($type) === FALSE) {
			return FALSE;
		}

		if($eFinancialYear['cDocument']->empty()) {
			return TRUE;
		}

		$cDocument = $eFinancialYear['cDocument']->find(fn($eDocument) => $eDocument['type'] === $type);
		if($cDocument->empty()) {
			return TRUE;
		}

		$eDocument = $cDocument->first();
		return in_array($eDocument['generation'], [Document::FAIL, Document::SUCCESS]);

	}

	/**
	 * Supprime les contenus PDF que plus personne ne désigne, fichier stocké compris.
	 *
	 * Deux tables pointent sur PdfContent, Pdf et Document, et l'anti-join doit les
	 * écarter toutes les deux. Ne regarder que Pdf laissait la porte ouverte à la suppression d'un
	 * contenu encore servi par un document — la mesure dit que le cas ne se produit pas aujourd'hui
	 * (les 283 contenus de documents de la copie de production sont tous aussi référencés par une
	 * ligne Pdf), donc rien n'a été détruit, mais rien ne garantissait que ça dure.
	 *
	 * Document n'a pas de colonne id : son unicité est le couple (exercice, type). Le
	 * test d'absence porte donc sur m3.content et non sur m3.id, qui n'existe pas.
	 *
	 * $contentIds restreint le balayage à une liste connue, pour une suppression d'exercice qui n'a
	 * pas à passer en revue toute la structure.
	 */
	public static function clean(?array $contentIds = NULL): void {

		if($contentIds === []) {
			return;
		}

		$cPdfContent = self::getOrphanContents($contentIds);

		foreach($cPdfContent as $ePdfContent) {

			// Le hash vient de l'envoi du fichier, qui suit la création du contenu : un envoi qui échoue laisse un contenu sans fichier
			if($ePdfContent['hash'] !== NULL) {
				$path = new \media\FinancialYearPdfUi()->getBasenameByHash($ePdfContent['hash']);
				\media\MediaSetting::$mediaDriver->delete($path);
			}

			PdfContentLib::delete($ePdfContent);

		}
	}

	/**
	 * Les contenus PDF que ni un Pdf ni un Document ne désignent plus, parmi $contentIds, ou parmi tous si
	 * $contentIds vaut NULL.
	 */
	private static function getOrphanContents(?array $contentIds): \Collection {

		// Toutes les colonnes qualifiées : trois tables sont en jeu et elles partagent id et content.
		// whereId() poserait un « id » nu, que MySQL refuse en « Column 'id' is ambiguous ».
		$mPdfContent = PdfContent::model()
			->select('id', 'hash')
			->join(Pdf::model(), 'm1.id = m2.content', 'LEFT')
			->join(Document::model(), 'm1.id = m3.content', 'LEFT')
			->where(new \Sql('m2.id IS NULL'))
			->where(new \Sql('m3.content IS NULL'));

		if($contentIds !== NULL) {
			$mPdfContent->where('m1.id', 'IN', $contentIds);
		}

		return $mPdfContent->getCollection();

	}

	/**
	 * Les contenus PDF que porte un exercice, documents et états confondus. À relever *avant* de
	 * supprimer les lignes qui les désignent : PdfContent ne porte aucune référence vers l'exercice,
	 * et un contenu que plus rien ne désigne n'est plus rattachable à quoi que ce soit. Mesuré sur
	 * la copie de production : 558 contenus dans 64 bases sont déjà dans cet état.
	 *
	 * $type restreint le relevé aux contenus d'un seul type de document.
	 */
	public static function getContentIds(FinancialYear $eFinancialYear, ?string $type = NULL): array {

		$pdf = Pdf::model()
			->select('content')
			->whereFinancialYear($eFinancialYear)
			->whereType($type, if: $type !== NULL)
			->where('content IS NOT NULL')
			->getCollection()
			->getColumnCollection('content')
			->getIds();

		$document = Document::model()
			->select('content')
			->whereFinancialYear($eFinancialYear)
			->whereType($type, if: $type !== NULL)
			->where('content IS NOT NULL')
			->getCollection()
			->getColumnCollection('content')
			->getIds();

		return array_values(array_unique(array_merge($pdf, $document)));

	}

	/**
	 * Supprime le document enregistré d'un type, ses deux lignes et son fichier, sans le refaire : l'écran le
	 * produit à la volée, seule l'API servait la version enregistrée.
	 *
	 * Le fichier quitte le disque après le COMMIT : effacé dans la transaction, il manquerait à la ligne qu'un
	 * rollback remettrait en place. Un contenu qu'une autre ligne désigne encore reste.
	 *
	 * Un contenu enregistré avant que son type de média existe n'a pas de ligne média, et `deleteFiles()` ne part
	 * que de ces lignes : son fichier s'efface donc ici, après le COMMIT, sans ligne qu'un rollback puisse remettre.
	 */
	public static function deleteByType(FinancialYear $eFinancialYear, string $type): void {

		$contentIds = self::getContentIds($eFinancialYear, $type);
		$hashesWithoutMedia = [];

		Document::model()->beginTransaction();

			Pdf::model()
				->whereFinancialYear($eFinancialYear)
				->whereType($type)
				->delete();

			Document::model()
				->whereFinancialYear($eFinancialYear)
				->whereType($type)
				->delete();

			if($contentIds !== []) {

				$cPdfContent = self::getOrphanContents($contentIds);

				$hashesWithMedia = \media\Media::model()
					->select('hash')
					->whereType('financial-year-pdf')
					->whereHash('IN', $cPdfContent->getColumn('hash'))
					->getCollection()
					->getColumn('hash');

				foreach($cPdfContent as $ePdfContent) {

					if(in_array($ePdfContent['hash'], $hashesWithMedia, TRUE)) {
						new \media\FinancialYearPdfLib()->deleteByHash($ePdfContent['hash']);
					} else {
						$hashesWithoutMedia[] = $ePdfContent['hash'];
					}

					PdfContentLib::delete($ePdfContent);

				}

			}

		Document::model()->commit();

		\media\MediaLib::deleteFiles();

		foreach($hashesWithoutMedia as $hash) {
			\media\MediaSetting::$mediaDriver->delete(new \media\FinancialYearPdfUi()->getBasenameByHash($hash));
		}

	}

	public static function countWaiting(FinancialYear $eFinancialYear): int {

		return Document::model()
			->whereFinancialYear($eFinancialYear)
			->whereGeneration('IN', [Document::PROCESSING, Document::NOW, Document::WAITING])
			->where('createdAt >= NOW() - INTERVAL 10 MINUTE')
			->count();

	}

	public static function getContent(FinancialYear $eFinancialYear, string $type): ?string {

		$eDocument = Document::model()
			->select(['content' => PdfContent::getSelection()])
			->whereFinancialYear($eFinancialYear)
			->whereType($type)
			->get();

		if($eDocument->empty()) {
			return NULL;
		}

		return \overview\PdfLib::getContentByPdf($eDocument['content']);

	}

	public static function updateDocument(FinancialYear $eFinancialYear, string $type, Pdf $ePdf): bool {

		return (Document::model()
			->whereFinancialYear($eFinancialYear)
			->whereType($type)
			->whereGeneration('IN', Document::PROCESSING)
			->update(['generation' => Document::SUCCESS, 'generationAt' => new \Sql('NOW()'), 'content' => $ePdf['content']]) > 0);

	}

	/**
	 * Rend la main sur un document dont la génération s'est interrompue.
	 *
	 * Un document laissé en PROCESSING n'est repris par personne : `generate()` comme
	 * `canGenerate()` n'acceptent que SUCCESS et FAIL.
	 */
	public static function markFailed(FinancialYear $eFinancialYear, string $type): void {

		Document::model()
			->whereFinancialYear($eFinancialYear)
			->whereType($type)
			->whereGeneration(Document::PROCESSING)
			->update(['generation' => Document::FAIL, 'generationAt' => new \Sql('NOW()')]);

	}

	public static function queueGeneration(\structure\Structure $eStructure): void {

		\queue\QueueLib::push($eStructure['id'], self::GENERATE, $eStructure['id']);

	}

	public static function generateByTask(\queue\Task $eTask): void {

		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		// Ouverte avant ses fonctionnalités : la file sert ses tâches dans un seul processus, où la structure de la
		// tâche précédente ne borne pas la lecture de celle-ci
		\structure\StructureLib::connectDatabase($eStructure);

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			return;
		}

		self::generateWaiting($eStructure, lastTry: ($eTask['tries'] + 1 >= \queue\QueueLib::TRIES));

		// Une demande poussée pendant la génération est absorbée par la tâche en cours, que la file
		// ne réarme pas : c'est à cette tâche de repasser pour les documents demandés entre-temps.
		if(Document::model()->whereGeneration(Document::WAITING)->exists()) {
			throw new \queue\TaskPostponed('Documents requested during the generation', minutes: 1);
		}

	}

	/**
	 * Un document en échec repasse en attente pour l'essai suivant de la file, et en échec au dernier,
	 * d'où il se régénère à la main.
	 */
	public static function generateWaiting(\structure\Structure $eStructure, bool $lastTry): void {

		$cDocument = Document::model()
			->select(Document::getSelection() + ['financialYear' => FinancialYear::getSelection()])
			->whereGeneration(Document::WAITING)
			->getCollection();

		$exception = NULL;

		foreach($cDocument as $eDocument) {

			$updated = Document::model()
				->whereFinancialYear($eDocument['financialYear'])
				->whereGeneration(Document::WAITING)
				->whereType($eDocument['type'])
				->update(['generation' => Document::PROCESSING]);

			if($updated === 0) {
				continue;
			}

			try {

				$ePdf = \overview\PdfLib::generate($eStructure, $eDocument['financialYear'], $eDocument['type']);

				self::updateDocument($eDocument['financialYear'], $eDocument['type'], $ePdf);

			} catch(\Throwable $e) {

				// La génération peut lever dans sa propre transaction : sans l'annuler, la remise en
				// état et les documents suivants y entreraient, et partiraient dans le rollBack() de la file.
				Document::model()->rollBack();

				if($lastTry) {
					self::markFailed($eDocument['financialYear'], $eDocument['type']);
				} else {
					Document::model()
						->whereFinancialYear($eDocument['financialYear'])
						->whereType($eDocument['type'])
						->whereGeneration(Document::PROCESSING)
						->update(['generation' => Document::WAITING]);
				}

				$exception ??= $e;

			}

		}

		if($exception !== NULL) {
			throw $exception;
		}

	}

	public static function generate(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $type): ?string {

		Document::model()->beginTransaction();

		$eDocument = Document::model()
			->select(Document::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereType($type)
			->get();

		if($eDocument->empty()) {

			$eDocument = new Document([
				'financialYear' => $eFinancialYear,
				'type' => $type,
				'generation' => Document::PROCESSING,
			]);
			Document::model()->insert($eDocument);

			$generate = TRUE;

		} else {

			$updated = Document::model()
				->whereFinancialYear($eFinancialYear)
				->whereType($type)
				->whereGeneration('IN', [Document::SUCCESS, Document::FAIL])
				->update($eDocument, ['generation' => Document::PROCESSING]);

			$generate = ($updated === 1);

		}

		if($generate === FALSE) {
			return NULL;
		}

		$ePdf = \overview\PdfLib::generate($eStructure, $eFinancialYear, $type);

		self::updateDocument($eFinancialYear, $type, $ePdf);

		Document::model()->commit();

		return \overview\PdfLib::getContentByPdf($ePdf['content']);

	}

	/**
	 * Appelé au moment de la clôture d'un exercice
	 * => On regénère tous les documents
	 */
	public static function regenerateAll(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $types = []): void {

		if(empty($types)) {
			$types = [
				self::CLOSING_PROVISIONAL,
				self::SIG,
				self::INCOME_STATEMENT, self::INCOME_STATEMENT_DETAILED,
				self::ASSET_AMORTIZATION, self:: ASSET_ACQUISITION,
				self::BALANCE, self:: BALANCE_DETAILED,
				self::CLOSING, self::CLOSING_DETAILED,
				self::BOOK,
			];
		}

		// Un document que l'exercice ne propose pas serait généré pour n'être jamais servi
		$types = array_values(array_filter($types, fn(string $type) => self::acceptType($eFinancialYear, $type)));

		foreach($types as $type) {

			$eDocument = new Document([
				'type' => $type,
				'financialYear' => $eFinancialYear,
				'generation' => Document::WAITING
			]);

			Document::model()
				->option('add-replace')
				->insert($eDocument);

		}

		if(count($types) > 0) {
			self::queueGeneration($eStructure);
		}

	}


}
