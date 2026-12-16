<?php
namespace preaccounting;

/**
 * Vérificateur de conformité d'un fichier FEC (Fichier des Écritures Comptables).
 *
 * Contrôles issus de l'article A47 A-1 du Livre des Procédures Fiscales (arrêté du 29 juillet 2013)
 * et du comportement de l'outil officiel « Test Compta Demat » de la DGFiP :
 * https://github.com/DGFiP/Test-Compta-Demat
 *
 * check() ne lit ni le framework ni la base : il lit un fichier et renvoie un rapport structuré,
 * render() le met en forme pour un terminal. Le régime de l'exercice, qui décide des champs admis
 * à blanc, se lit dans acceptBlankFields() par la page CLI preaccounting/configure/fec-check.
 *
 * Codé par Claude Code.
 */
class FecCheckLib {

	const EXEMPLES_DEFAUT = 5;

	// Champs attendus, dans l'ordre (casse officielle de l'arrêté)
	const CHAMPS_DEBIT_CREDIT = [
		'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate', 'CompteNum', 'CompteLib',
		'CompAuxNum', 'CompAuxLib', 'PieceRef', 'PieceDate', 'EcritureLib',
		'Debit', 'Credit', 'EcritureLet', 'DateLet', 'ValidDate', 'Montantdevise', 'Idevise',
	];

	const CHAMPS_MONTANT_SENS = [
		'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate', 'CompteNum', 'CompteLib',
		'CompAuxNum', 'CompAuxLib', 'PieceRef', 'PieceDate', 'EcritureLib',
		'Montant', 'Sens', 'EcritureLet', 'DateLet', 'ValidDate', 'Montantdevise', 'Idevise',
	];

	// Admis à blanc pour un contribuable à l'impôt sur le revenu en BA ou en BNC (A. 47 A-1, VIII 3°, 5° et 7°)
	const CHAMPS_BLANCS_BA_BNC = ['JournalCode', 'JournalLib', 'CompteNum'];

	// Champs complémentaires autorisés en fin de ligne (BA/BNC en comptabilité de trésorerie)
	const CHAMPS_COMPLEMENTAIRES = ['DateRglt', 'ModeRglt', 'NatOp', 'IdClient'];

	// Index des champs (positions fixes dès lors que l'en-tête est dans l'ordre)
	const COL_JOURNAL_CODE = 0;
	const COL_JOURNAL_LIB = 1;
	const COL_ECRITURE_NUM = 2;
	const COL_ECRITURE_DATE = 3;
	const COL_COMPTE_NUM = 4;
	const COL_COMPTE_LIB = 5;
	const COL_COMP_AUX_NUM = 6;
	const COL_COMP_AUX_LIB = 7;
	const COL_PIECE_REF = 8;
	const COL_PIECE_DATE = 9;
	const COL_ECRITURE_LIB = 10;
	const COL_DEBIT = 11;  // ou Montant
	const COL_CREDIT = 12; // ou Sens
	const COL_ECRITURE_LET = 13;
	const COL_DATE_LET = 14;
	const COL_VALID_DATE = 15;
	const COL_MONTANT_DEVISE = 16;
	const COL_IDEVISE = 17;

	/**
	 * Contrôle un fichier FEC et renvoie un rapport structuré.
	 *
	 * En cas d'erreur irrécupérable (fichier illisible, vide, séparateur introuvable), le rapport
	 * porte une clé 'fatal' (message) et rien d'autre n'est calculé.
	 *
	 * $blancsAdmis : l'exercice relève du VIII de l'article (impôt sur le revenu en BA ou en BNC),
	 * JournalCode, JournalLib et CompteNum peuvent alors être vides. Voir acceptBlankFields().
	 *
	 * @return array{fatal?: string, filename: string, separateurLabel: string, modele: string,
	 *   nbColonnes: int, nbLignes: int, nbEcritures: int, journaux: list<string>, debit: int,
	 *   credit: int, dateMin: ?string, dateMax: ?string, anomalies: array, ok: list<string>,
	 *   errors: int, warnings: int}
	 */
	public static function check(string $filepath, int $exemples = self::EXEMPLES_DEFAUT, bool $blancsAdmis = FALSE): array {

		$exemples = max(1, $exemples);

		if(is_file($filepath) === FALSE or is_readable($filepath) === FALSE) {
			return ['fatal' => "Fichier introuvable ou illisible : ".$filepath];
		}

		$anomalies = [];
		$ok = [];

		/* --- Contrôle du nom de fichier --- */

		$nom = basename($filepath);
		$dateCloture = NULL;

		if(preg_match('/^(\d{9})FEC(\d{8})/i', $nom, $m)) {

			[$y, $mo, $d] = [(int)substr($m[2], 0, 4), (int)substr($m[2], 4, 2), (int)substr($m[2], 6, 2)];
			if(checkdate($mo, $d, $y)) {
				$dateCloture = $m[2];
				$ok[] = "Nom de fichier conforme (SIREN ".$m[1].", clôture ".self::dateFr($m[2]).")";
			} else {
				self::add($anomalies, 'warning', 'nom.date', "Nom de fichier : la date de clôture « ".$m[2]." » n'est pas une date valide", $exemples);
			}

		} else {
			self::add($anomalies, 'warning', 'nom.format', "Nom de fichier non conforme : « ".$nom." » — attendu SirenFECAAAAMMJJ (ex. 123456789FEC20241231.txt)", $exemples);
		}

		/* --- Lecture, encodage, en-tête --- */

		$handle = fopen($filepath, 'r');
		if($handle === FALSE) {
			return ['fatal' => "Impossible d'ouvrir le fichier."];
		}

		$premiereLigne = fgets($handle);
		if($premiereLigne === FALSE) {
			fclose($handle);
			return ['fatal' => "Le fichier est vide."];
		}

		// BOM UTF-8
		if(str_starts_with($premiereLigne, "\xEF\xBB\xBF")) {
			$premiereLigne = substr($premiereLigne, 3);
			self::add($anomalies, 'warning', 'encodage.bom', "Le fichier commence par un BOM UTF-8 : certains outils de l'administration le refusent, préférez un fichier sans BOM", $exemples);
		}

		$premiereLigne = rtrim($premiereLigne, "\r\n");

		// Détection du séparateur sur l'en-tête
		$separateur = NULL;
		$separateurLabel = NULL;
		foreach(["\t" => 'tabulation', '|' => '« | »', ';' => '« ; »', ',' => '« , »'] as $candidat => $label) {
			if(substr_count($premiereLigne, $candidat) >= 10) {
				$separateur = $candidat;
				$separateurLabel = $label;
				break;
			}
		}

		if($separateur === NULL) {
			fclose($handle);
			return ['fatal' => "Impossible de détecter le séparateur de zones sur la ligne d'en-tête.\nEn-tête lue : ".substr($premiereLigne, 0, 200)];
		}

		// OTF propose deux exports : le FEC officiel (.txt, séparateur tabulation ou « | ») et un CSV
		// tableur (séparateur virgule ou point-virgule, champs pouvant être encadrés de guillemets). Les
		// deux sont acceptés en entrée ; seul le .txt est cependant transmissible à l'administration. En
		// CSV, les zones sont lues avec un vrai parseur (str_getcsv) pour gérer les séparateurs internes.
		$isCsv = in_array($separateur, [',', ';'], TRUE);

		if($isCsv) {
			self::add($anomalies, 'warning', 'format.csv', "Fichier CSV (export tableur, séparateur ".$separateurLabel.") : non transmissible tel quel à l'administration, utilisez l'export FEC au format .txt. Les contrôles de contenu ci-dessous restent valables.", $exemples);
		} else {
			$ok[] = "Séparateur de zones conforme (".$separateurLabel.")";
		}

		/* --- Contrôle de l'en-tête --- */

		$colonnes = $isCsv
			? array_map(fn($col) => trim((string)$col), str_getcsv($premiereLigne, $separateur, '"', ''))
			: array_map(fn($col) => trim(trim($col), "\" \xC2\xA0"), explode($separateur, $premiereLigne));
		$colonnesMin = array_map(mb_strtolower(...), $colonnes);

		// Seules les 18 premières colonnes sont imposées : une colonne libre nommée « Sens » ne change pas de modèle
		$modele = in_array('sens', array_slice($colonnesMin, 0, count(self::CHAMPS_DEBIT_CREDIT)), TRUE) ? 'montant-sens' : 'debit-credit';
		$champsAttendus = $modele === 'montant-sens' ? self::CHAMPS_MONTANT_SENS : self::CHAMPS_DEBIT_CREDIT;

		$erreurEntete = FALSE;
		foreach($champsAttendus as $position => $champ) {

			$attendu = mb_strtolower($champ);

			if(isset($colonnesMin[$position]) === FALSE) {
				self::add($anomalies, 'error', 'entete.manquant', "En-tête : champ obligatoire « ".$champ." » manquant (colonne ".($position + 1).")", $exemples);
				$erreurEntete = TRUE;
			} else if($colonnesMin[$position] !== $attendu) {
				self::add($anomalies, 'error', 'entete.ordre', "En-tête : colonne ".($position + 1)." = « ".$colonnes[$position]." » au lieu de « ".$champ." » (les 18 premiers champs doivent être dans l'ordre de l'arrêté)", $exemples);
				$erreurEntete = TRUE;
			}

		}

		// Champs au-delà des 18 : les champs complémentaires BA/BNC sont admis, le reste est signalé
		$complementaires = array_map(mb_strtolower(...), self::CHAMPS_COMPLEMENTAIRES);
		$indexDateRglt = NULL;
		foreach(array_slice($colonnesMin, count($champsAttendus), NULL, TRUE) as $position => $colonne) {
			if(in_array($colonne, $complementaires, TRUE)) {
				if($colonne === 'daterglt') {
					$indexDateRglt = $position;
				}
			} else {
				self::add($anomalies, 'warning', 'entete.supplementaire', "En-tête : champ supplémentaire « ".$colonnes[$position]." » (colonne ".($position + 1).") hors spécification — à documenter dans la notice explicative", $exemples);
			}
		}

		if($erreurEntete === FALSE) {
			$ok[] = "En-tête conforme : ".count($colonnes)." colonnes, modèle ".($modele === 'montant-sens' ? 'Montant/Sens' : 'Débit/Crédit');
		}

		$nbColonnes = count($colonnes);

		/* --- Parcours des lignes --- */

		$champsObligatoires = [
			self::COL_JOURNAL_CODE => 'JournalCode',
			self::COL_JOURNAL_LIB => 'JournalLib',
			self::COL_ECRITURE_NUM => 'EcritureNum',
			self::COL_COMPTE_NUM => 'CompteNum',
			self::COL_COMPTE_LIB => 'CompteLib',
			self::COL_PIECE_REF => 'PieceRef',
			self::COL_ECRITURE_LIB => 'EcritureLib',
		];

		if($blancsAdmis) {
			$champsObligatoires = array_diff($champsObligatoires, self::CHAMPS_BLANCS_BA_BNC);
			$ok[] = "Champs ".implode(', ', self::CHAMPS_BLANCS_BA_BNC)." admis à blanc (exercice à l'impôt sur le revenu en bénéfices agricoles)";
		}

		$champsDates = [
			self::COL_ECRITURE_DATE => ['EcritureDate', TRUE],
			self::COL_PIECE_DATE => ['PieceDate', TRUE],
			self::COL_DATE_LET => ['DateLet', FALSE],
			self::COL_VALID_DATE => ['ValidDate', TRUE],
		];

		$numLigne = 1; // l'en-tête est la ligne 1
		$nbLignes = 0;
		$totalDebit = 0;
		$totalCredit = 0;
		$ecritures = [];      // 'journal|num' => solde en centimes
		$ecrituresLigne = []; // 'journal|num' => première ligne rencontrée
		$journaux = [];
		$dateMin = NULL;
		$dateMax = NULL;
		$encodageErreurs = 0;
		$encodageIso = 0;

		while(($ligne = fgets($handle)) !== FALSE) {

			$numLigne++;
			$ligne = rtrim($ligne, "\r\n");

			if(trim($ligne) === '') {
				// Une dernière ligne vide (fin de fichier) est tolérée
				if(feof($handle) === FALSE) {
					self::add($anomalies, 'error', 'structure.ligneVide', "Ligne vide au milieu du fichier", $exemples, $numLigne);
				}
				continue;
			}

			$nbLignes++;

			// Encodage : UTF-8 valide, sinon ISO 8859-15 supposé (admis), sinon caractères invalides
			if(mb_check_encoding($ligne, 'UTF-8') === FALSE) {
				if(mb_check_encoding($ligne, 'ISO-8859-15')) {
					$encodageIso++;
					$ligne = mb_convert_encoding($ligne, 'UTF-8', 'ISO-8859-15');
				} else {
					$encodageErreurs++;
				}
			}

			if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', str_replace("\t", '', $ligne))) {
				self::add($anomalies, 'error', 'structure.caractereControle', "Caractère de contrôle interdit dans la ligne", $exemples, $numLigne);
			}

			$champs = $isCsv
				? array_map(fn($col) => (string)($col ?? ''), str_getcsv($ligne, $separateur, '"', ''))
				: explode($separateur, $ligne);

			if(count($champs) !== $nbColonnes) {
				self::add($anomalies, 'error', 'structure.nbChamps', "Nombre de zones incorrect : attendu ".$nbColonnes." zones par ligne", $exemples, $numLigne, count($champs)." zones");
				continue;
			}

			// Zones entre guillemets : non prévu par l'arrêté
			$guillemets = FALSE;
			foreach($champs as $i => $champ) {
				$champ = trim($champ);
				if(strlen($champ) >= 2 and $champ[0] === '"' and str_ends_with($champ, '"')) {
					$champs[$i] = substr($champ, 1, -1);
					$guillemets = TRUE;
				} else {
					$champs[$i] = $champ;
				}
			}
			if($guillemets) {
				self::add($anomalies, 'warning', 'structure.guillemets', "Zones encadrées de guillemets : non prévu par l'arrêté, certains outils les liront comme faisant partie de la valeur", $exemples, $numLigne);
			}

			// Champs alphanumériques obligatoires
			foreach($champsObligatoires as $index => $nomChamp) {
				if(trim($champs[$index]) === '') {
					self::add($anomalies, 'error', "champ.vide.".$nomChamp, "Champ obligatoire « ".$nomChamp." » vide", $exemples, $numLigne);
				}
			}

			// Dates
			$dates = [];
			foreach($champsDates as $index => [$nomChamp, $obligatoire]) {

				$valeur = $champs[$index];

				if(self::estVide($valeur)) {
					if($obligatoire) {
						self::add($anomalies, 'error', "champ.vide.".$nomChamp, "Champ obligatoire « ".$nomChamp." » vide", $exemples, $numLigne);
					}
					continue;
				}

				[$statut, $normalisee] = self::parseDate($valeur);

				if($statut === 'invalide') {
					self::add($anomalies, 'error', "date.invalide.".$nomChamp, "« ".$nomChamp." » n'est pas une date valide", $exemples, $numLigne, $valeur);
				} else {
					if($statut === 'format') {
						self::add($anomalies, 'error', "date.format.".$nomChamp, "« ".$nomChamp." » n'est pas au format AAAAMMJJ sans séparateur", $exemples, $numLigne, $valeur);
					}
					$dates[$index] = $normalisee;
				}

			}

			if(isset($dates[self::COL_ECRITURE_DATE])) {

				$date = $dates[self::COL_ECRITURE_DATE];
				if($dateMin === NULL or $date < $dateMin) {
					$dateMin = $date;
				}
				if($dateMax === NULL or $date > $dateMax) {
					$dateMax = $date;
				}

				if($dateCloture !== NULL and $date > $dateCloture) {
					self::add($anomalies, 'warning', 'date.horsPeriode', "EcritureDate postérieure à la date de clôture du nom de fichier (".self::dateFr($dateCloture).")", $exemples, $numLigne, self::dateFr($date));
				}

				if(isset($dates[self::COL_VALID_DATE]) and $dates[self::COL_VALID_DATE] < $date) {
					self::add($anomalies, 'warning', 'date.validation', "ValidDate antérieure à EcritureDate", $exemples, $numLigne);
				}

			}

			// CompteNum : doit commencer par au moins 3 chiffres
			$compte = trim($champs[self::COL_COMPTE_NUM]);
			if($compte !== '' and preg_match('/^\d{3}/', $compte) !== 1) {
				self::add($anomalies, 'error', 'compte.racine', "CompteNum doit commencer par trois chiffres (plan comptable)", $exemples, $numLigne, $compte);
			}

			// CompAuxNum / CompAuxLib vont par paire
			$auxNum = trim($champs[self::COL_COMP_AUX_NUM]) !== '';
			$auxLib = trim($champs[self::COL_COMP_AUX_LIB]) !== '';
			if($auxNum !== $auxLib) {
				self::add($anomalies, 'warning', 'compte.auxiliaire', "CompAuxNum et CompAuxLib doivent être renseignés ensemble", $exemples, $numLigne);
			}

			// Lettrage : DateLet obligatoire si EcritureLet, et réciproquement
			$let = trim($champs[self::COL_ECRITURE_LET]) !== '';
			$dateLet = self::estVide($champs[self::COL_DATE_LET]) === FALSE;
			if($let and $dateLet === FALSE) {
				self::add($anomalies, 'error', 'lettrage.dateManquante', "DateLet vide alors qu'EcritureLet est renseigné", $exemples, $numLigne);
			} else if($let === FALSE and $dateLet) {
				self::add($anomalies, 'warning', 'lettrage.sansCode', "DateLet renseignée sans EcritureLet", $exemples, $numLigne);
			}

			// Montants
			$debit = 0;
			$credit = 0;
			$montantInvalide = FALSE;

			if($modele === 'debit-credit') {

				foreach([self::COL_DEBIT => 'Debit', self::COL_CREDIT => 'Credit'] as $index => $nomChamp) {

					$valeur = trim($champs[$index]);
					if($valeur === '') {
						continue; // zone vide = 0
					}

					[$statut, $centimes] = self::parseMontant($valeur);

					if($statut === 'invalide') {
						self::add($anomalies, 'error', "montant.invalide.".$nomChamp, "« ".$nomChamp." » n'est pas un montant valide (virgule décimale, sans séparateur de milliers)", $exemples, $numLigne, $valeur);
						$montantInvalide = TRUE;
						continue;
					}
					if($statut === 'point') {
						self::add($anomalies, 'warning', "montant.point.".$nomChamp, "« ".$nomChamp." » utilise le point comme séparateur décimal : la virgule est attendue", $exemples, $numLigne, $valeur);
					}

					if($index === self::COL_DEBIT) {
						$debit = $centimes;
					} else {
						$credit = $centimes;
					}

				}

				if($debit !== 0 and $credit !== 0) {
					self::add($anomalies, 'warning', 'montant.debitEtCredit', "Débit et Crédit renseignés (non nuls) sur la même ligne", $exemples, $numLigne);
				} else if($debit === 0 and $credit === 0 and $montantInvalide === FALSE) {
					self::add($anomalies, 'warning', 'montant.nul', "Ligne d'écriture avec Débit = Crédit = 0", $exemples, $numLigne);
				}

			} else {

				$valeur = trim($champs[self::COL_DEBIT]); // Montant
				$sens = mb_strtoupper(trim($champs[self::COL_CREDIT])); // Sens

				[$statut, $centimes] = self::parseMontant($valeur === '' ? '0' : $valeur);

				if($statut === 'invalide') {
					self::add($anomalies, 'error', 'montant.invalide.Montant', "« Montant » n'est pas un montant valide (virgule décimale, sans séparateur de milliers)", $exemples, $numLigne, $valeur);
					$centimes = 0;
				} else if($statut === 'point') {
					self::add($anomalies, 'warning', 'montant.point.Montant', "« Montant » utilise le point comme séparateur décimal : la virgule est attendue", $exemples, $numLigne, $valeur);
				}

				if(in_array($sens, ['D', '+1'], TRUE)) {
					$debit = abs($centimes);
				} else if(in_array($sens, ['C', '-1'], TRUE)) {
					$credit = abs($centimes);
				} else {
					self::add($anomalies, 'error', 'montant.sens', "« Sens » doit valoir D ou C (ou +1/-1)", $exemples, $numLigne, $sens);
				}

			}

			// Devise : Montantdevise et Idevise vont par paire
			$montantDevise = trim($champs[self::COL_MONTANT_DEVISE]);
			$idevise = trim($champs[self::COL_IDEVISE]);
			if($montantDevise !== '' and self::estVide($montantDevise) === FALSE) {
				if($idevise === '') {
					self::add($anomalies, 'error', 'devise.idManquant', "Idevise vide alors que Montantdevise est renseigné", $exemples, $numLigne);
				} else if(preg_match('/^[A-Za-z]{3}$/', $idevise) !== 1) {
					self::add($anomalies, 'warning', 'devise.format', "Idevise n'est pas un code devise ISO 4217 (3 lettres)", $exemples, $numLigne, $idevise);
				}
			}

			// DateRglt (BA/BNC en trésorerie) : contrôle de format si renseignée
			if($indexDateRglt !== NULL and self::estVide($champs[$indexDateRglt] ?? NULL) === FALSE) {
				[$statut, ] = self::parseDate($champs[$indexDateRglt]);
				if($statut === 'invalide') {
					self::add($anomalies, 'error', 'date.invalide.DateRglt', "« DateRglt » n'est pas une date valide", $exemples, $numLigne, $champs[$indexDateRglt]);
				} else if($statut === 'format') {
					self::add($anomalies, 'error', 'date.format.DateRglt', "« DateRglt » n'est pas au format AAAAMMJJ sans séparateur", $exemples, $numLigne, $champs[$indexDateRglt]);
				}
			}

			// Cumuls pour les équilibres
			$totalDebit += $debit;
			$totalCredit += $credit;

			$journal = trim($champs[self::COL_JOURNAL_CODE]);
			$numEcriture = trim($champs[self::COL_ECRITURE_NUM]);
			$cleEcriture = $journal.'|'.$numEcriture;

			$ecritures[$cleEcriture] = ($ecritures[$cleEcriture] ?? 0) + $debit - $credit;
			$ecrituresLigne[$cleEcriture] ??= $numLigne;

			if(isset($journaux[$journal]) === FALSE) {
				$journaux[$journal] = ['debit' => 0, 'credit' => 0];
			}
			$journaux[$journal]['debit'] += $debit;
			$journaux[$journal]['credit'] += $credit;

		}

		fclose($handle);

		/* --- Contrôles globaux --- */

		if($nbLignes === 0) {
			self::add($anomalies, 'error', 'structure.vide', "Le fichier ne contient aucune ligne d'écriture", $exemples);
		}

		if($encodageErreurs > 0) {
			self::add($anomalies, 'error', 'encodage.invalide', $encodageErreurs." ligne(s) contiennent des caractères ni UTF-8 ni ISO 8859-15", $exemples);
		} else if($encodageIso > 0) {
			$ok[] = "Encodage ISO 8859-15 détecté (".$encodageIso." lignes accentuées) — admis par l'arrêté";
		} else {
			$ok[] = "Encodage UTF-8/ASCII valide";
		}

		// Équilibre de chaque écriture (JournalCode + EcritureNum)
		$desequilibres = 0;
		foreach($ecritures as $cle => $solde) {
			if($solde !== 0) {
				$desequilibres++;
				if($desequilibres <= $exemples) {
					[$journal, $num] = explode('|', $cle, 2);
					self::add($anomalies, 'error', 'equilibre.ecriture', "Écriture non équilibrée (débit ≠ crédit au sein d'un même EcritureNum)", $exemples, $ecrituresLigne[$cle], "journal « ".$journal." », écriture « ".$num." », solde ".self::euros($solde));
				} else {
					self::add($anomalies, 'error', 'equilibre.ecriture', "Écriture non équilibrée (débit ≠ crédit au sein d'un même EcritureNum)", $exemples);
				}
			}
		}
		if($desequilibres === 0 and count($ecritures) > 0) {
			$ok[] = "Chaque écriture est équilibrée (".number_format(count($ecritures), 0, ',', ' ')." écritures)";
		}

		// Équilibre global
		if($totalDebit !== $totalCredit) {
			self::add($anomalies, 'error', 'equilibre.global', "Le fichier n'est pas équilibré : débit ".self::euros($totalDebit)." ≠ crédit ".self::euros($totalCredit)." (écart ".self::euros(abs($totalDebit - $totalCredit)).")", $exemples);
		} else if($nbLignes > 0) {
			$ok[] = "Équilibre global débit/crédit (".self::euros($totalDebit).")";
		}

		return [
			'filename' => $nom,
			'separateurLabel' => $separateurLabel,
			'modele' => $modele,
			'nbColonnes' => $nbColonnes,
			'nbLignes' => $nbLignes,
			'nbEcritures' => count($ecritures),
			'journaux' => array_keys($journaux),
			'debit' => $totalDebit,
			'credit' => $totalCredit,
			'dateMin' => $dateMin,
			'dateMax' => $dateMax,
			'anomalies' => $anomalies,
			'ok' => $ok,
			'errors' => self::countSeverite($anomalies, 'error'),
			'warnings' => self::countSeverite($anomalies, 'warning'),
		];

	}

	/**
	 * Le VIII de l'article A. 47 A-1 vise le contribuable à l'impôt sur le revenu en BA ou en BNC.
	 * Le micro-BA est toujours à l'impôt sur le revenu, le réel le dit par incomeTax. Un réel dont
	 * l'impôt n'est pas renseigné est à l'impôt sur le revenu s'il est tenu en trésorerie : elle
	 * n'est ouverte qu'au régime simplifié des BA (CGI, art. 74), que l'IS exclut (CGI, art. 209 I).
	 * Tenu à l'engagement, il peut être à l'IS, et le micro-entreprise ne dit pas s'il s'agit de
	 * BNC ou de BIC : l'exigence entière reste. Un réel hors bénéfice agricole n'est ni en BA ni en BNC.
	 */
	public static function acceptBlankFields(\financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['taxSystem', 'incomeTax', 'accountingType']);

		return match($eFinancialYear['taxSystem']) {
			\financialYear\FinancialYear::MICRO_BA => TRUE,
			\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL => (
				$eFinancialYear['incomeTax'] === \financialYear\FinancialYear::IR or
				($eFinancialYear['incomeTax'] === NULL and $eFinancialYear->isCashAccounting())
			),
			\financialYear\FinancialYear::MICRO_ENTREPRISE, \financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL, \financialYear\FinancialYear::REEL_NORMAL_GENERAL => FALSE,
		};

	}

	/**
	 * Met en forme un rapport de check() pour un terminal (couleurs ANSI si sortie interactive).
	 */
	public static function render(array $result): string {

		$tty = (\PHP_SAPI === 'cli' and function_exists('posix_isatty') and defined('STDOUT') and @posix_isatty(STDOUT));
		$c = fn(string $code, string $texte) => $tty ? "\033[".$code."m".$texte."\033[0m" : $texte;

		if(isset($result['fatal'])) {
			return $c('1;31', "Fichier FEC illisible")."\n".$result['fatal']."\n";
		}

		$h = "\n".$c('1', "Contrôle de conformité FEC")." — ".$result['filename']."\n";
		$h .= str_repeat('─', 70)."\n";

		$libModele = $result['modele'] === 'montant-sens' ? 'Montant/Sens' : 'Débit/Crédit';
		$h .= "Séparateur : ".$result['separateurLabel']." · Modèle : ".$libModele." · Colonnes : ".$result['nbColonnes']."\n";
		$h .= "Lignes d'écritures : ".number_format($result['nbLignes'], 0, ',', ' ')
			." · Écritures : ".number_format($result['nbEcritures'], 0, ',', ' ')
			." · Journaux : ".count($result['journaux'])." (".implode(', ', array_map(fn($j) => $j === '' ? '∅' : $j, $result['journaux'])).")\n";
		$h .= "Totaux : débit ".self::euros($result['debit'])." · crédit ".self::euros($result['credit'])."\n";
		if($result['dateMin'] !== NULL) {
			$h .= "Période des écritures : ".self::dateFr($result['dateMin'])." → ".self::dateFr($result['dateMax'])."\n";
		}

		foreach(['error' => ["ERREURS — points à corriger", '31'], 'warning' => ["AVERTISSEMENTS — points de vigilance", '33']] as $severite => [$titre, $couleur]) {

			$liste = array_filter($result['anomalies'], fn($a) => $a['severite'] === $severite);
			if($liste === []) {
				continue;
			}

			$h .= "\n".$c('1;'.$couleur, ($severite === 'error' ? '✗ ' : '⚠ ').$titre)."\n";

			foreach($liste as $anomalie) {

				$occurrences = $anomalie['count'] > 1 ? ' — '.number_format($anomalie['count'], 0, ',', ' ').' occurrence(s)' : '';
				$h .= '  • '.$anomalie['message'].$occurrences."\n";

				if($anomalie['lignes'] !== []) {
					$extra = $anomalie['count'] > count($anomalie['lignes']) ? ', …' : '';
					$h .= $c('2', '    lignes : '.implode(', ', $anomalie['lignes']).$extra)."\n";
				}
				foreach($anomalie['details'] as $i => $detail) {
					$h .= $c('2', '      l. '.($anomalie['lignes'][$i] ?? '?').' : '.$detail)."\n";
				}

			}

		}

		if($result['ok'] !== []) {
			$h .= "\n".$c('1;32', '✓ Contrôles passés')."\n";
			foreach($result['ok'] as $libelle) {
				$h .= $c('32', '  • '.$libelle)."\n";
			}
		}

		$h .= "\n".str_repeat('─', 70)."\n";
		if($result['errors'] > 0) {
			$h .= $c('1;31', "Résultat : NON CONFORME")." — ".$result['errors']." type(s) d'erreur, ".$result['warnings']." avertissement(s)\n\n";
		} else if($result['warnings'] > 0) {
			$h .= $c('1;33', "Résultat : CONFORME avec avertissements")." — ".$result['warnings']." point(s) de vigilance\n\n";
		} else {
			$h .= $c('1;32', "Résultat : CONFORME")."\n\n";
		}

		return $h;

	}

	/* --- Helpers --- */

	private static function add(array &$anomalies, string $severite, string $code, string $message, int $exemples, ?int $ligne = NULL, ?string $detail = NULL): void {

		if(isset($anomalies[$code]) === FALSE) {
			$anomalies[$code] = [
				'severite' => $severite,
				'message' => $message,
				'count' => 0,
				'lignes' => [],
				'details' => [],
			];
		}

		$anomalies[$code]['count']++;

		if($ligne !== NULL and count($anomalies[$code]['lignes']) < $exemples) {
			$anomalies[$code]['lignes'][] = $ligne;
			if($detail !== NULL) {
				$anomalies[$code]['details'][] = $detail;
			}
		}

	}

	private static function countSeverite(array $anomalies, string $severite): int {

		$n = 0;
		foreach($anomalies as $anomalie) {
			if($anomalie['severite'] === $severite) {
				$n++;
			}
		}
		return $n;

	}

	// Une zone facultative remplie de zéros, tirets, barres ou espaces est considérée vide (tolérance DGFiP)
	private static function estVide(?string $valeur): bool {
		return $valeur === NULL or trim($valeur, " 0-/\t\xC2\xA0") === '';
	}

	/**
	 * Vérifie une date : retourne [statut, AAAAMMJJ|NULL]
	 * statut : 'ok', 'format' (parseable mais pas AAAAMMJJ), 'invalide'
	 */
	private static function parseDate(string $valeur): array {

		$valeur = trim($valeur);

		if(preg_match('/^(\d{4})(\d{2})(\d{2})$/', $valeur, $m)) {
			if(checkdate((int)$m[2], (int)$m[3], (int)$m[1]) and (int)$m[1] >= 1900 and (int)$m[1] <= 2099) {
				return ['ok', $valeur];
			}
			return ['invalide', NULL];
		}

		// Formats reconnus par l'outil DGFiP mais non conformes à l'arrêté (AAAAMMJJ sans séparateur)
		if(preg_match('/^(\d{4})[-\/.](\d{2})[-\/.](\d{2})/', $valeur, $m) and checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			return ['format', $m[1].$m[2].$m[3]];
		}
		if(preg_match('/^(\d{2})[-\/.](\d{2})[-\/.](\d{4})/', $valeur, $m) and checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
			return ['format', $m[3].$m[2].$m[1]];
		}

		return ['invalide', NULL];

	}

	/**
	 * Vérifie un montant : retourne [statut, centimes|NULL]
	 * statut : 'ok', 'point' (séparateur décimal « . »), 'invalide'
	 */
	private static function parseMontant(string $valeur): array {

		$valeur = str_replace("\xC2\xA0", '', trim($valeur));
		$statut = 'ok';

		// Le signe se place au premier ou au dernier caractère (article A. 47 A-1 du LPF, XII 2°)
		if(preg_match('/^([0-9.,]+)([+-])$/', $valeur, $m)) {
			$valeur = $m[2].$m[1];
		}

		if(preg_match('/^([+-]?)(\d+)(?:,(\d+))?$/', $valeur, $m)) {
			// conforme : virgule décimale
		} else if(preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', $valeur, $m)) {
			$statut = 'point';
		} else {
			return ['invalide', NULL];
		}

		$centimes = (int)round(((float)($m[2].'.'.($m[3] ?? '0'))) * 100);
		if($m[1] === '-') {
			$centimes = -$centimes;
		}

		return [$statut, $centimes];

	}

	private static function dateFr(string $aaaammjj): string {
		return substr($aaaammjj, 6, 2).'/'.substr($aaaammjj, 4, 2).'/'.substr($aaaammjj, 0, 4);
	}

	private static function euros(int $centimes): string {
		return number_format($centimes / 100, 2, ',', ' ').' €';
	}

}
