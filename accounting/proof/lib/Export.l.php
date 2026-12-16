<?php
namespace proof;

/**
 * L'export des justificatifs d'un exercice en un ZIP (R-29), sur la page Justificatifs, offre perdue
 * comprise (CL-44).
 *
 * Le ZIP d'un exercice suit ce que le justificatif justifie (G2-5), et non sa date de conservation :
 * un ticket de septembre déposé en octobre part avec l'exercice clos en septembre. L'effacement garde
 * sa propre règle (`ProofLib::applyStored()`), comptée depuis le dépôt : l'archive ne change rien à ce
 * qui s'efface. Les fichiers sont rangés par mois de la date du justificatif, ou de son dépôt quand
 * aucune date n'est lue ni saisie (G3-10), ceux d'un dossier dans un répertoire au nom du dossier
 * (DO-9), et nommés par cette date et leur nom d'origine. Un tableau
 * `justificatifs.csv` porte ce que le justificatif dit de lui-même et relie chaque fichier à ses
 * rattachements.
 *
 * L'archive s'écrit sur le disque, un fichier à la fois : un exercice peut porter des centaines de
 * fichiers de plusieurs mégaoctets, qui ne tiennent pas ensemble en mémoire.
 */
class ExportLib {

	const CSV = 'justificatifs.csv';

	/**
	 * Les justificatifs de l'exercice avec leurs rattachements, leur chemin dans l'archive
	 * (`exportPath`) et le total de leur TVA (`vat`, NULL sans ventilation), dans l'ordre de leur
	 * date (`Proof::getDate()`). `$folders` nomme le répertoire de chaque dossier.
	 */
	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear, array $folders): \Collection {

		$cProof = self::applyFinancialYear(Proof::model()->select(['id', 'name', 'fileName', 'type', 'files', 'status', 'nature', 'date', 'number', 'amount', 'vatByRate', 'thirdPartyName', 'thirdParty' => ['name'], 'folder', 'customFolder' => ['name'], 'createdAt']), $eFinancialYear, $eFinancialYear['id'] === \financialYear\FinancialYearLib::getAll()->first()['id'])
			->sort(new \Sql('COALESCE(m1.date, DATE(m1.createdAt)), m1.id'))
			->getCollection(index: 'id');

		ProofLib::fillLinks($cProof);

		$ccFile = FileLib::getByProofs($cProof->getIds());

		foreach($cProof as $eProof) {
			$eProof['cFile'] = $ccFile->offsetExists($eProof['id']) ? $ccFile[$eProof['id']] : new \Collection();
		}

		$paths = [];

		foreach($cProof as $eProof) {
			$eProof['exportPath'] = self::getPath($eProof, $folders, $paths);
			$eProof['vat'] = ($eProof['vatByRate'] === NULL) ? NULL : round(array_sum(array_column($eProof['vatByRate'], 'amount')), 2);
		}

		return $cProof;

	}

	/**
	 * Les exercices dont le ZIP n'est pas vide, le dernier clos en tête : c'est celui qu'on vient
	 * chercher après une clôture.
	 */
	public static function getFinancialYears(): \Collection {

		$cFinancialYearAll = \financialYear\FinancialYearLib::getAll();
		$eFinancialYearLast = $cFinancialYearAll->first();

		$cFinancialYear = $cFinancialYearAll->find(fn($eFinancialYear) => self::applyFinancialYear(new ProofModel(), $eFinancialYear, $eFinancialYear['id'] === $eFinancialYearLast['id'])->exists());
		$eFinancialYearClosed = $cFinancialYear->find(fn($eFinancialYear) => $eFinancialYear->isClosed(), limit: 1, default: new \financialYear\FinancialYear());

		if($eFinancialYearClosed->empty()) {
			return $cFinancialYear;
		}

		return new \Collection([$eFinancialYearClosed['id'] => $eFinancialYearClosed])->appendCollection($cFinancialYear);

	}

	/**
	 * Un justificatif part avec l'exercice de ce qu'il justifie : l'exercice de l'écriture, la date de
	 * l'opération bancaire ou de la ligne de caisse. Celui qui ne justifie rien part avec l'exercice
	 * de sa date, ou à défaut de son dépôt, comme celui qui est rangé dans un dossier, fixe ou libre
	 * (DL-7). Un contrat
	 * d'emprunt ou de location vaut en plus pour chaque exercice qui suit sa date, où il court
	 * (DO-9). Le dernier exercice (`$isLast`) prend aussi les dates
	 * postérieures à sa fin, qu'aucun exercice ne porte encore. Sans la corbeille, et seulement si le
	 * fichier est encore là.
	 */
	public static function applyFinancialYear(ProofModel $mProof, \financialYear\FinancialYear $eFinancialYear, bool $isLast): ProofModel {

		$eFinancialYear->expects(['id', 'startDate', 'endDate']);

		$endDate = $isLast ? NULL : $eFinancialYear['endDate'];

		$date = 'COALESCE(m1.date, DATE(m1.createdAt))';
		$dateIn = $date.' >= '.$mProof->format($eFinancialYear['startDate']).(($endDate === NULL) ? '' : ' AND '.$date.' <= '.$mProof->format($endDate));

		$cited = [
			new OperationModel()
				->where('s1.proof', new \Sql('m1.id'))
				->join(new \journal\OperationModel(), 's1.hash = s2.hash')
				->where('s2.financialYear', $eFinancialYear['id'])
				->existsSql(),
			new CashflowModel()
				->where('s1.proof', new \Sql('m1.id'))
				->join(new \bank\CashflowModel(), 's1.cashflow = s2.id')
				->where('s2.date', '>=', $eFinancialYear['startDate'])
				->where('s2.date', '<=', $endDate, if: $endDate !== NULL)
				->existsSql(),
			new CashModel()
				->where('s1.proof', new \Sql('m1.id'))
				->join(new \cash\CashModel(), 's1.cash = s2.id')
				->where('s2.date', '>=', $eFinancialYear['startDate'])
				->where('s2.date', '<=', $endDate, if: $endDate !== NULL)
				->existsSql(),
			'((NOT '.ProofLib::getAttachedSql().' OR m1.folder IS NOT NULL OR m1.customFolder IS NOT NULL) AND '.$dateIn.')',
			'(m1.folder IN ('.$mProof->format(Proof::LOAN).', '.$mProof->format(Proof::LEASE).')'.(($endDate === NULL) ? '' : ' AND '.$date.' <= '.$mProof->format($endDate)).')',
		];

		return $mProof
			->where(new \Sql('('.implode(' OR ', $cited).')', 'bool'))
			->where(new FileModel()->whereProof(new \Sql('m1.id'))->whereHash('!=', NULL)->existsSql())
			->whereStatus('!=', Proof::DELETED);

	}

	/**
	 * Un chemin libre de l'archive : `AAAA-MM/AAAA-MM-JJ nom.ext`, ou `<dossier>/AAAA-MM-JJ nom.ext` pour
	 * un justificatif rangé, qu'aucun mois ne découpe (DO-7), au nom que la structure a donné à un dossier
	 * libre (DL-7), suivi de « (2) », « (3) »… quand deux
	 * justificatifs du même jour portent le même nom. `$paths` garde les chemins déjà pris. Un
	 * justificatif de plusieurs pages y est un PDF (R-03b).
	 */
	public static function getPath(Proof $eProof, array $folders, array &$paths): string {

		$eProof->expects(['name', 'fileName', 'files', 'folder', 'customFolder']);

		// Un nom donné par la structure, de fichier ou de dossier, ne porte rien qu'un système de fichiers refuse
		$clean = fn(string $value): string => preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '-', $value);

		// Le nom donné par la structure l'emporte dans l'archive comme à l'écran (R-40), l'extension
		// restant celle du fichier, sans la doubler quand le nom donné la porte déjà
		$downloadName = $eProof->getDownloadName();
		$downloadExtension = pathinfo($downloadName, PATHINFO_EXTENSION);

		if($eProof['name'] === NULL) {
			$name = $downloadName;
		} else if(mb_strtolower(pathinfo($eProof['name'], PATHINFO_EXTENSION)) === mb_strtolower($downloadExtension)) {
			$name = $eProof['name'];
		} else {
			$name = $eProof['name'].'.'.$downloadExtension;
		}
		$name = $clean($name);

		$extension = pathinfo($name, PATHINFO_EXTENSION);
		$base = ($extension === '') ? $name : mb_substr($name, 0, -mb_strlen($extension) - 1);
		$suffix = ($extension === '') ? '' : '.'.$extension;

		$date = $eProof->getDate();

		if($eProof['folder'] !== NULL) {
			$directory = $folders[$eProof['folder']];
		} else if($eProof['customFolder']->notEmpty()) {
			// Un nom qui commence par un point ferait d'un dossier « .. » une sortie de l'archive à la décompression
			$directory = preg_replace('/^\.+/u', '-', $clean($eProof['customFolder']['name']));
		} else {
			$directory = substr($date, 0, 7);
		}

		$prefix = $directory.'/'.$date.' '.$base;

		$path = $prefix.$suffix;
		$position = 2;

		while(isset($paths[$path])) {
			$path = $prefix.' ('.$position++.')'.$suffix;
		}

		$paths[$path] = TRUE;

		return $path;

	}

	/**
	 * Écrit l'archive dans un fichier temporaire et rend son chemin, à retirer par l'appelant après
	 * l'envoi. Chaque contenu passe par un fichier temporaire, retiré aussitôt ajouté.
	 */
	public static function build(\Collection $cProof, string $csv): string {

		// tempnam() crée le fichier qu'il nomme, et PharData n'écrit qu'un nom en .zip : l'archive prend
		// un nom voisin, et le fichier créé par tempnam() est retiré. L'extension zip n'est pas installée
		// partout, Phar l'est avec PHP (précédent : help/lib/Run.l.php).
		$base = tempnam(sys_get_temp_dir(), 'proof');
		unlink($base);

		$file = $base.'.zip';

		$archive = new \PharData($file);

		// Sans tampon, chaque ajout réécrit l'archive entière : 400 fichiers prennent 30,8 s au lieu de
		// 8,0 s (mesuré par l'architecte, passe 10).
		$archive->startBuffering();

		foreach($cProof as $eProof) {

			$temporary = tempnam(sys_get_temp_dir(), 'proof');

			try {

				// La passe de nuit peut effacer les fichiers entre la lecture de la liste et l'envoi.
				if(FileLib::write($eProof, $temporary) === FALSE) {
					continue;
				}

				$archive->addFile($temporary, $eProof['exportPath']);

			} finally {
				unlink($temporary);
			}

		}

		$archive->addFromString(self::CSV, $csv);

		$archive->stopBuffering();

		unset($archive);

		return $file;

	}

}
?>
