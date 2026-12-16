<?php
namespace help;

/**
 * Les exercices que la structure déclare dans sa demande d'aide, chacun avec son fichier des
 * écritures comptables, ou rattaché à l'archive d'un autre exercice qui les contient tous.
 */
class YearLib extends YearCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['endDate', 'taxSystem', 'accountingMode', 'accountingType', 'gaecFormat', 'associates'];
	}

	public static function getSelection(): array {

		return [
			'id', 'accountingHelp', 'endDate', 'taxSystem', 'accountingMode', 'accountingType', 'gaecFormat', 'associates', 'createdAt',
			'fecArchive' => ['endDate', 'cFile' => self::getFileSelection()],
			'cFile' => self::getFileSelection(),
		];

	}

	private static function getFileSelection(): \ModuleModel {

		return new FileModel()
			->select(FileLib::getSelection())
			->sort(['id' => SORT_ASC])
			->delegateCollection('year');

	}

	public static function getByAccountingHelp(\company\AccountingHelp $eAccountingHelp): \Collection {

		if($eAccountingHelp->empty()) {
			return new \Collection();
		}

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		return Year::model()
			->select(self::getSelection())
			->whereAccountingHelp($eAccountingHelp)
			->sort(['endDate' => SORT_DESC])
			->getCollection();

	}

	public static function getNew(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): Year {

		$e = new Year([
			'accountingHelp' => new \company\AccountingHelp(['structure' => $eStructure]),
			'endDate' => NULL,
			'taxSystem' => NULL,
			'accountingMode' => NULL,
			'accountingType' => NULL,
			'gaecFormat' => NULL,
			'associates' => NULL,
		]);

		if($eFinancialYear->notEmpty()) {

			$e->merge($eFinancialYear->extracts(['taxSystem', 'accountingMode', 'gaecFormat', 'associates']));

			// Au livre des recettes, la trésorerie de l'exercice est imposée, pas choisie : la reprendre la
			// présélectionnerait si la personne passe la ligne au plan comptable.
			if($eFinancialYear['accountingMode'] === \financialYear\FinancialYear::ACCOUNTING) {
				$e['accountingType'] = $eFinancialYear['accountingType'];
			}

		}

		return $e;

	}

	public static function buildFromInput(\company\AccountingHelp $eAccountingHelp, array $input, array $fecNames): array {

		$cYear = new \Collection();
		$archives = [];
		$endDates = [];

		$indexes = is_array($input['endDate'] ?? NULL) ? array_keys($input['endDate']) : [];
		$archivesInput = is_array($input['fecArchive'] ?? NULL) ? $input['fecArchive'] : [];

		foreach($indexes as $index) {

			// build() ne pose pas une valeur qu'il refuse : la date vide reste à NULL.
			$eYear = new Year([
				'accountingHelp' => $eAccountingHelp,
				'endDate' => NULL,
				'fecArchive' => new Year(),
			]);

			$eYear->buildIndex(self::getPropertiesCreate(), $input, $index);

			if($eYear['endDate'] !== NULL) {

				if(in_array($eYear['endDate'], $endDates, TRUE)) {
					Year::fail('endDate.duplicate', wrapper: 'endDate['.$index.']');
				}

				$endDates[] = $eYear['endDate'];

			}

			$archive = $archivesInput[$index] ?? '';

			if(is_string($archive) === FALSE) {
				Year::fail('fecArchive.invalid', wrapper: 'fecArchive['.$index.']');
			} else if($archive !== '') {
				$archives[$index] = $archive;
			} else if(array_key_exists($index, $fecNames) === FALSE) {
				Year::fail('fec.missing', wrapper: 'fec['.$index.']');
			}

			$cYear[$index] = $eYear;

		}

		if($cYear->empty()) {
			Year::fail('empty', wrapper: 'endDate');
		}

		foreach($archives as $index => $archive) {

			if(
				$cYear->offsetExists($archive) === FALSE or
				array_key_exists($archive, $archives) or
				array_key_exists($archive, $fecNames) === FALSE or
				mb_strtolower(pathinfo($fecNames[$archive], PATHINFO_EXTENSION)) !== 'zip'
			) {
				Year::fail('fecArchive.invalid', wrapper: 'fecArchive['.$index.']');
			}

		}

		return [$cYear, $archives];

	}

	/**
	 * Chaque FEC déposé, sur la ligne qui le porte. Appelé dès « Continuer » et de nouveau à l'envoi : le
	 * contrôle de l'étape 1 se contourne, celui de l'envoi décide.
	 *
	 * @param array<int|string, array{name: string, content: string}> $fecFiles
	 */
	public static function checkFecFiles(array $fecFiles): void {

		foreach($fecFiles as $index => $file) {
			if(FileLib::isFec($file['name'], $file['content']) === FALSE) {
				Year::fail('fec.invalid', wrapper: 'fec['.$index.']');
			}
		}

	}

	/**
	 * @param array $statementFiles les bilans et comptes de résultat, par index de ligne : ils se rangent sur
	 * leur exercice, y compris quand son FEC est dans l'archive d'un autre
	 */
	public static function createFromInput(\company\AccountingHelp $eAccountingHelp, array $input, array $fecFiles, array $statementFiles = []): \Collection {

		\company\AccountingHelpLib::expectConnected($eAccountingHelp);

		$fw = new \FailWatch();

		[$cYear, $archives] = self::buildFromInput($eAccountingHelp, $input, array_map(fn(array $file) => $file['name'], $fecFiles));
		self::checkFecFiles($fecFiles);

		$fw->validate();

		// Le contrôle des bilans les lit comme des PDF : une pièce d'un autre format ne s'y lirait pas, et le
		// formulaire ne propose que `.pdf`, qu'un envoi à la main contourne.
		foreach($statementFiles as $files) {
			foreach($files as $file) {
				if(FileLib::isPdf($file['content']) === FALSE) {
					throw new \FailAction('help\\File::notPdf');
				}
			}
		}

		foreach($cYear as $index => $eYear) {

			self::create($eYear);

			if(array_key_exists($index, $archives) === FALSE) {
				FileLib::store($eAccountingHelp, File::FEC, $fecFiles[$index], $eYear);
			}

			foreach($statementFiles[$index] ?? [] as $file) {
				FileLib::store($eAccountingHelp, File::FINANCIAL_STATEMENTS, $file, $eYear);
			}

		}

		foreach($archives as $index => $archive) {

			$eYear = $cYear[$index];
			$eYear['fecArchive'] = $cYear[$archive];

			self::update($eYear, ['fecArchive']);

		}

		return $cYear;

	}

	/**
	 * Les exercices déclarés des demandes d'aide que `$accountingHelpKept` ne garde pas, à la réinitialisation de la
	 * comptabilité (`ResetLib::reset()`) : une demande traitée s'efface avec la comptabilité, et ce qui
	 * cite une demande absente aussi. Sans demande gardée, tout s'efface. Rend les identifiants effacés,
	 * lus sous verrou.
	 */
	public static function deleteForReset(array $accountingHelpKept): array {

		$cYear = Year::model()
			->select('id')
			->whereAccountingHelp('NOT IN', $accountingHelpKept, if: $accountingHelpKept !== [])
			->option('for-update')
			->getCollection();

		foreach($cYear as $eYear) {
			self::delete($eYear);
		}

		return $cYear->getIds();

	}

}
?>
