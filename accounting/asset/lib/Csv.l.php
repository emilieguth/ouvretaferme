<?php
namespace asset;

Class CsvLib {

	/**
	 * Ce que la reprise saisie a d'incohérent : le montant déjà amorti doit approcher l'amortissement
	 * théorique cumulé jusqu'à la borne de reprise, c'est-à-dire le début de l'exercice courant.
	 *
	 * Un écart reste un simple avertissement tant que le plan court encore : il peut venir d'une
	 * méthode antérieure différente ou d'arrondis, et les périodes suivantes le résorberont.
	 *
	 * Il devient bloquant quand le plan est DÉJÀ ACHEVÉ à la date de reprise : plus aucune période ne
	 * restera à courir, et ce qui manque au cumul ne s'amortira jamais — il restera au bilan jusqu'à
	 * la sortie du bien, et aucun écran ne permet de corriger ce montant après l'import.
	 *
	 * Mesuré avant ce blocage : 8 fiches importées dans cet état sur le parc, 290,21 € de reliquat
	 * mort, toutes passées malgré l'avertissement.
	 *
	 * Tolérance dans les deux sens : 2 % du théorique, au moins 1 €.
	 */
	public static function getResumeErrors(array $asset, \financialYear\FinancialYear $eFinancialYear): array {

		$vide = ['errors' => [], 'warning' => NULL];

		// Une reprise due au seul plan fiscal ne donne pas de passé au plan économique. Sans reprise,
		// Asset::build() refuse déjà (economicAmortization.unresumed) : un seul refus par ligne.
		if(
			$asset['economicAmortization'] != 0.0 and
			$asset['economicMode'] !== Asset::WITHOUT and
			self::getResumeDate($asset, $eFinancialYear) !== NULL and
			self::getPlanStartDate($asset, 'economic') >= $eFinancialYear['startDate']
		) {
			return ['errors' => ['economicAmortizationUnstarted'], 'warning' => NULL];
		}

		// Une ligne sans date de mise en service n'a aucun plan à contrôler, et le contrôle ne sait
		// pas s'en passer : il remonte jusqu'à l'exercice qui contient cette date, une recherche qui
		// ne converge jamais quand il n'y en a pas.
		if(
			($asset['accountId'] ?? NULL) === NULL or
			$asset['startDate'] === NULL or
			$asset['economicMode'] === \asset\Asset::WITHOUT or
			$asset['startDate'] >= $eFinancialYear['startDate']
		) {
			return $vide;
		}

		$theoretical = AmortizationLib::getTheoreticalAmortizationBefore(
			new Asset([
				'accountLabel' => \account\AccountLabelLib::pad($asset['account']),
				'value' => $asset['value'],
				'residualValue' => $asset['residualValue'],
				'economicMode' => $asset['economicMode'],
				'economicDuration' => $asset['economicDuration'],
				'economicDurationScale' => 'month',
				'fiscalMode' => $asset['fiscalMode'],
				'fiscalDuration' => $asset['fiscalDuration'],
				'fiscalDurationScale' => 'month',
				'startDate' => $asset['startDate'],
				'acquisitionDate' => $asset['acquisitionDate'],
				'resumeDate' => NULL,
				'endedDate' => NULL,
				'isExcess' => FALSE,
				'cRevision' => new \Collection(),
			]),
			$eFinancialYear['startDate']
		);

		$tolerance = max(1.0, round($theoretical * 0.02, 2));
		$ecart = round($asset['economicAmortization'] - $theoretical, 2);

		$endDate = AssetLib::updateEndDate(new Asset([
			'startDate' => $asset['startDate'],
			'economicDuration' => $asset['economicDuration'],
			'economicMode' => $asset['economicMode'],
		]));

		// Le sens de l'écart compte, mais un seul est atteignable : sur un plan achevé le théorique
		// vaut la base entière, donc un cumul EXCÉDENTAIRE dépasserait la valeur du bien, ce que
		// Asset::build() refuse déjà (economicAmortization.tooMuch). Seul le manque arrive ici.
		if($endDate < $eFinancialYear['startDate'] and -$ecart > $tolerance) {
			return ['errors' => ['economicAmortizationEnded'], 'warning' => NULL];
		}

		// Un cumul NUL sur un bien mis en service avant la reprise n'est pas un écart de méthode, c'est
		// une absence : aucune manière d'amortir ne rend zéro après des années de service. Laisser
		// passer revenait à ré-amortir le bien en entier — mesuré : 41 fiches importées ainsi sur le
		// parc, 19 165 € qui allaient être amortis une seconde fois.
		//
		// Les écarts NON nuls restent de simples avertissements : là, le montant déclaré fait foi.
		// Seuil mesuré sur la VALEUR DU BIEN, non sur le théorique : celui-ci est minuscule pour une
		// fiche mise en service peu avant la reprise, et la tolérance s'y effondrerait sur son plancher
		// d'un euro — bloquant alors une reprise pour cinq euros d'amortissement.
		$seuil = max(1.0, round(($asset['value'] - $asset['residualValue']) * 0.02, 2));

		if($asset['economicAmortization'] == 0.0 and $theoretical > $seuil) {
			return ['errors' => ['economicAmortizationMissing'], 'warning' => NULL];
		}

		if(abs($ecart) > $tolerance) {
			return ['errors' => [], 'warning' => $theoretical];
		}

		return $vide;

	}

	/**
	 * Lu sur la ligne du fichier et non sur l'élément : Asset::build() annule l'acquisition d'une
	 * immobilisation en cours, et reprend l'acquisition quand le livre des recettes ne poste pas de mise
	 * en service (startDate.inconsistency). Le dégressif part du premier jour du mois d'acquisition et un
	 * exercice commence un premier du mois : l'acquisition précède l'exercice quand ce départ le fait.
	 */
	private static function getPlanStartDate(array $asset, string $type): ?string {

		if(
			$asset['startDate'] !== NULL and
			$asset[$type.'Mode'] === Asset::LINEAR
		) {
			return $asset['startDate'];
		}

		return $asset['acquisitionDate'];

	}

	/**
	 * Le début de l'exercice quand l'un des deux plans est parti avant lui, aucune date sinon. Un
	 * mode « sans » n'a pas de départ : il ne compte que si les deux plans le sont, et l'acquisition
	 * juge alors. Une ligne sans date garde la reprise : rien ne dit que le bien est de l'exercice.
	 * La reprise que `Asset::isResumeObsolete()` dit sans objet n'est pas posée, `build()` la
	 * refuserait sur une date que l'utilisateur n'a pas saisie.
	 */
	public static function getResumeDate(array $asset, \financialYear\FinancialYear $eFinancialYear): ?string {

		$startDates = [];

		foreach(['economic', 'fiscal'] as $type) {
			if($asset[$type.'Mode'] !== Asset::WITHOUT) {
				$startDates[] = self::getPlanStartDate($asset, $type);
			}
		}

		if($startDates === []) {
			$startDates[] = $asset['acquisitionDate'];
		}

		if(min($startDates) >= $eFinancialYear['startDate']) {
			return NULL;
		}

		// Au livre des recettes, `build()` remplace une mise en service absente par l'acquisition (startDate.inconsistency)
		$eAsset = new Asset([
			'acquisitionDate' => $asset['acquisitionDate'],
			'startDate' => $eFinancialYear->isCashReceipts() ? ($asset['startDate'] ?? $asset['acquisitionDate']) : $asset['startDate'],
			'economicMode' => $asset['economicMode'],
			'fiscalMode' => $asset['fiscalMode'],
		]);

		if($eAsset->isResumeObsolete($eFinancialYear['startDate'])) {
			return NULL;
		}

		return $eFinancialYear['startDate'];

	}

	public static function importAssets(\financialYear\FinancialYear $eFinancialYear, array $assets, ?string $fileName = NULL, ?string $fileContent = NULL): bool {

		$fw = new \FailWatch();

		$cAsset = new \Collection();

		foreach($assets as $asset) {

			// La fin du plan se demande au Lib et ne se recalcule pas : la formule d'ici oubliait le
			// dernier jour retiré (`- 1 day`), et toute fiche importée finissait un jour plus tard
			// qu'une fiche saisie à l'écran, avec le passage en statut « terminée » décalé d'autant.
			$endDate = AssetLib::updateEndDate(new Asset([
				'startDate' => $asset['startDate'],
				'economicDuration' => $asset['economicDuration'],
				'economicMode' => $asset['economicMode'],
			]));

			// Une immobilisation en cours (compte 23x) n'a pas de plan : elle attend son virement vers
			// le compte définitif. AssetLib::create() pose ce statut pour une saisie à l'écran ; sans
			// lui ici, la fiche importée restait ONGOING et page/index.p.php refusait ensuite de la
			// transformer (NotExistsAction), ne laissant que la ressaisie à la main.
			if(AssetLib::isInProgress($asset['account'])) {
				$status = Asset::WAITING;
			} else if($endDate !== NULL and $endDate < $eFinancialYear['startDate']) {
				$status = Asset::ENDED;
			} else {
				$status = Asset::ONGOING;
			}

			$eAccount = \account\AccountLib::getById($asset['accountId']);

			// L'ordre des clés est l'ordre des contrôles : Asset::build() ne juge une propriété que sur
			// celles déjà construites. Le numéro vient après le compte, dont il se déduit au livre des recettes
			// (accountLabel.class) et dont il prolonge le préfixe ailleurs (accountLabel.consistency). La date
			// de reprise vient après les deux dates qu'elle compare (resumeDate.inconsistent), et avant les deux
			// montants qui l'exigent (unresumed).
			$values = [
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad($asset['account']),
				'value' => $asset['value'],
				'residualValue' => $asset['residualValue'],
				'description' => $asset['description'],
				'economicMode' => $asset['economicMode'],
				'economicDuration' => $asset['economicDuration'],
				'economicDurationScale' => 'month',
				'fiscalMode' => $asset['fiscalMode'],
				'fiscalDuration' => $asset['fiscalDuration'],
				'fiscalDurationScale' => 'month',
				'acquisitionDate' => $asset['acquisitionDate'],
				'startDate' => $asset['startDate'],
				'resumeDate' => self::getResumeDate($asset, $eFinancialYear),
				'economicAmortization' => $asset['economicAmortization'],
				'excessAmortization' => $asset['excessAmortization'] ?? 0.0,
				'endDate' => $endDate,
				'isGrant' => AssetLib::isGrant($asset['account']),
				'status' => $status,
			];

			$eAsset = new Asset();
			$l = new \PropertyList();
			$eAsset->build(array_keys($values), $values, $l);

			// build() ne pose pas une propriété qu'il refuse, et isExcessProfile() lit les deux
			// modes : sur une ligne refusée, l'appel lève avant que $fw->validate() n'ait rendu le
			// refus, et l'écran reçoit une exception à la place de son message. La ligne écartée
			// ici n'est pas perdue, son fail est déjà enregistré.
			if($l->getInvalidMessages() === []) {

				// Une fiche importée n'a aucun excédent réintégré à déduire : seule la cession partielle en pose un, sur la
				// part conservée qu'elle crée.
				$eAsset['reintegratedAmortization'] = 0.0;

				// L'import n'emprunte pas AssetLib::create() : sans ce calcul, une fiche importee avec
				// un plan fiscal plus rapide ou une valeur residuelle restait hors du derogatoire et ne
				// dotait jamais son 145.
				$eAsset['isExcess'] = AssetLib::hasFiscalDivergence($eAsset);

				$cAsset->append($eAsset);

			}

		}

		$fw->validate();

		Asset::model()->beginTransaction();

			Asset::model()->insert($cAsset);

		Asset::model()->commit();

		ExpenseLib::emptyCache();

		// Hors de la transaction : les fiches sont écrites, l'archive ne doit pas pouvoir les
		// emporter avec elle si elle échoue.
		if($fileContent !== NULL) {
			ImportLib::archive($eFinancialYear, $fileName ?? 'immobilisations.csv', $fileContent, $cAsset->count());
		}

		return TRUE;
	}

	public static function reset(\structure\Structure $eStructure): bool {

		return \Cache::redis()->delete('import-assets-'.$eStructure['id']);

	}

	public static function getAssets(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): ?array {

		$import = \Cache::redis()->get('import-assets-'.$eStructure['id']);

		if($import === FALSE) {
			return NULL;
		}

		$cAccount = \account\Account::model()
			->select('id', 'class')
			->or(
				fn() => $this->whereClass('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::GRANT_ASSET_CLASS.'%'),
			)
			->whereFinancialYear($eFinancialYear)
			->getCollection(NULL, NULL, 'class');

		$errorsCount = 0;
		$warningsCount = 0;
		$nonAmortizableCount = 0;
		$resumedCount = 0;

		$assets = $import['assets'];
		foreach($assets as $key => $asset) {

			$eAsset = new Asset([
			]);
			$errors = [];

			$l = new \PropertyList();

			// Même ordre qu'à l'écriture (importAssets()) : la date de reprise après les dates qu'elle
			// compare, avant les montants qui l'exigent.
			$properties = ['value', 'economicMode', 'fiscalMode', 'acquisitionDate', 'startDate', 'residualValue', 'resumeDate', 'economicAmortization', 'excessAmortization'];

			$eAccount = new \account\Account();
			$currentAccount = $asset['account'];
			while($eAccount->empty() and mb_strlen($currentAccount) >= 3) {
				if($cAccount->offsetExists($currentAccount)) {
					$eAccount = $cAccount->offsetGet($currentAccount);
				} else {
					$currentAccount = mb_substr($currentAccount, 0, mb_strlen($currentAccount) - 1);
				}
			}

			$asset['accountId'] = $eAccount->empty() ? NULL : $eAccount['id'];

			if($eAccount->empty()) {
				$errors[] = 'accountId';
			}

			// Un terrain, un droit au bail, un fonds commercial ou un aménagement permanent
			// (2125, en regard du 2121 « durables mais temporaires ») est une immobilisation
			// que le registre doit porter, mais que le plan comptable n'amortit pas. Le
			// fichier d'un cabinet lui donne pourtant un mode et une durée : la fiche entre
			// sans plan plutôt que d'être refusée, comme le produit le fait déjà d'une
			// immobilisation en cours (economicMode.prepare, Asset.e.php).
			$asset['nonAmortizableAccount'] = NULL;

			if(
				$asset['economicMode'] !== NULL and
				$asset['economicMode'] !== Asset::WITHOUT and
				$eAccount->notEmpty() and
				AmortizationLib::isAmortizable(new Asset(['accountLabel' => \account\AccountLabelLib::pad($asset['account'])])) === FALSE
			) {

				$asset['nonAmortizableAccount'] = $asset['account'];

				$asset['economicMode'] = Asset::WITHOUT;
				$asset['fiscalMode'] = Asset::WITHOUT;

				// Une durée sans plan n'a rien à décrire, et economicDuration.unexpected ne la
				// contrôle plus une fois le mode passé à « sans ».
				$asset['economicDuration'] = 0;
				$asset['fiscalDuration'] = 0;

			}

			$asset['resumeDate'] = self::getResumeDate($asset, $eFinancialYear);

			if($asset['resumeDate'] !== NULL) {
				$resumedCount++;
			}

			$assets[$key] = $asset;

			$eAsset->build($properties, array_filter($asset, fn($key) => in_array($key, $properties), ARRAY_FILTER_USE_KEY), $l);

			$errors = array_merge($errors, $l->getInvalidMessages());

			$errors = array_unique(array_filter($errors));
			$errorsCount += count($errors);

			// Contrôle de cohérence de la reprise, extrait pour être testable : il tient à lui seul la
			// règle qui décide entre un avertissement et un refus.
			['errors' => $resumeErrors, 'warning' => $resumeWarning] = self::getResumeErrors($asset, $eFinancialYear);

			$assets[$key]['errors'] = array_merge($errors, $resumeErrors);
			$errorsCount += count($resumeErrors);

			$assets[$key]['amortizationWarning'] = $resumeWarning;

			if($resumeWarning !== NULL) {
				$warningsCount++;
			}

			if($asset['nonAmortizableAccount'] !== NULL) {
				$nonAmortizableCount++;
			}

		}

		return [
			'import' => $assets,
			'errorsCount' => $errorsCount,
			'warningsCount' => $warningsCount,
			'nonAmortizableCount' => $nonAmortizableCount,
			'resumedCount' => $resumedCount,
			'resumeDate' => $eFinancialYear['startDate'],
			'fileName' => $import['fileName'] ?? NULL,
			'fileContent' => $import['fileContent'] ?? NULL,
		];

	}

	public static function uploadAssets(\structure\Structure $eStructure): bool {

		return \main\CsvLib::upload('import-assets-'.$eStructure['id'], function($assets) {

			$import = ['assets' => []];

			// Le fichier tel qu'il est arrivé voyage avec les lignes qu'on en tire : il ne sera
			// archivé qu'à l'import effectif, une prévisualisation abandonnée n'ayant rien produit
			// qui mérite d'être conservé.
			$import['fileName'] = $_FILES['csv']['name'] ?? 'immobilisations.csv';
			$import['fileContent'] = file_get_contents($_FILES['csv']['tmp_name']);

			$head = array_shift($assets);
			$expectedHead = ['account', 'description', 'value', 'economic_mode', 'economic_duration', 'economic_amortization', 'fiscal_mode', 'fiscal_duration', 'acquisition_date', 'start_date', 'residual_value'];

			// La colonne du dérogatoire est optionnelle : les fichiers antérieurs à son ajout
			// restent importables tels quels.
			if($head === array_merge($expectedHead, ['excess_amortization'])) {
				$expectedHead[] = 'excess_amortization';
			}

			if($head !== $expectedHead) {

				$import['assets'] = [];

			} else {

				foreach($assets as $asset) {

					if(count($asset) < count($expectedHead)) {
						$asset = array_merge($asset, array_fill(0, count($expectedHead) - count($asset), ''));
					} else if(count($expectedHead) < count($asset)) {
						$asset = array_slice($expectedHead, 0, count($expectedHead));
					}

					$line = array_combine($expectedHead, $asset) + [
						'account' => '',
						'description' => '',
						'value' => '',
						'economic_mode' => '',
						'economic_duration' => '',
						'economic_amortization' => '',
						'fiscal_mode' => '',
						'fiscal_duration' => '',
						'acquisition_date' => '',
						'start_date' => '',
						'residual_value' => '',
						'excess_amortization' => '',
					];

					$acquisitionDate = $line['acquisition_date'] ? \main\CsvLib::formatDateField($line['acquisition_date']) : NULL;
					$startDate = $line['start_date'] ? \main\CsvLib::formatDateField($line['start_date']) : $acquisitionDate;

					$economicMode = self::formatMode($line['economic_mode']);
					$fiscalMode = self::formatMode($line['fiscal_mode'] !== '' ? $line['fiscal_mode']:  $line['economic_mode']);

					$economicDuration = (int)$line['economic_duration'];
					$fiscalDuration = (int)($line['fiscal_duration'] !== '' ? $line['fiscal_duration'] : $line['economic_duration']);

					$value = \main\CsvLib::formatFloat($line['value']);
					$residualValue = \main\CsvLib::formatFloat($line['residual_value']);
					$economicAmortization = \main\CsvLib::formatFloat($line['economic_amortization']);
					$excessAmortization = \main\CsvLib::formatFloat($line['excess_amortization']);

					// CsvLib::upload() a déjà converti le fichier entier, mais il s'appuie sur
					// mb_detect_encoding() qui rend UTF-8 un peu trop volontiers : la reprise reste
					// utile quand il s'est trompé, et doit être sautée sinon, sous peine de rendre
					// « matériel » en « matÃ©riel ».
					$description = mb_check_encoding($line['description'], 'UTF-8')
						? $line['description']
						: iconv('CP1252', 'UTF-8', $line['description']);
					$account = trim($line['account'], '0');

					// Une ligne par immobilisation, dans l'ordre du fichier. Les lignes étaient indexées
					// par un hash de leurs valeurs, ce qui écartait silencieusement tout exemplaire
					// répétant un autre en tout point — deux serres identiques achetées le même jour
					// n'entraient qu'une fois. La clé n'est lue nulle part, et l'écran de
					// prévisualisation montre déjà les lignes avant l'import : un vrai doublon de
					// saisie s'y voit et s'y annule, une immobilisation perdue ne se voit pas.
					$import['assets'][] = [
						'acquisitionDate' => $acquisitionDate,
						'startDate' => $startDate,
						'economicMode' => $economicMode,
						'fiscalMode' => $fiscalMode,
						'economicDuration' => $economicDuration,
						'fiscalDuration' => $fiscalDuration,
						'value' => $value,
						'residualValue' => $residualValue,
						'economicAmortization' => $economicAmortization,
						'excessAmortization' => $excessAmortization,
						'description' => $description,
						'account' => $account,
					];
				}

			}

			return $import;

		});

	}

	private static function formatMode(mixed $value): ?string {

		return match(trim(mb_strtolower($value))) {
			's' => Asset::WITHOUT,
			'sans' => Asset::WITHOUT,
			'w' => Asset::WITHOUT,
			'l' => Asset::LINEAR,
			'lin' => Asset::LINEAR,
			'd' => Asset::DEGRESSIVE,
			'deg' => Asset::DEGRESSIVE,
			default => NULL,
		};

	}

}
