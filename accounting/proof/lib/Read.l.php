<?php
namespace proof;

/**
 * La lecture d'un justificatif, en tâche de fond (R-07, lot 2) : ses pages sont lues ensemble, dans
 * l'ordre, comme un seul document, et rendent un seul jeu de valeurs. Un Factur-X se lit dans son XML
 * (`invoicing\CiiReadLib`) ; tout autre justificatif passe à la lecture que l'installation déclare
 * (`ReaderLib`), qui rend ses valeurs sous la même forme. Le signe d'un avoir, le sens de la pièce et le
 * choix du tiers entre le vendeur et l'acheteur se font ici (`normalize()`).
 *
 * La lecture ne décide rien (R-08) : elle remplit des valeurs proposées, et ne réécrit jamais une
 * valeur corrigée à la main (`edited`). Ce qu'elle lit s'écrit, ce qu'elle ne lit pas reste vide : un
 * document qui n'est ni une facture, ni un avoir, ni un ticket garde ce qu'il imprime, comme autre
 * document (`Proof::isOther()`). Un document dont rien ne se lit, ou dont la lecture lève jusqu'au dernier
 * essai de la file, devient illisible sans lever (R-10).
 *
 * ⚠️ Un justificatif porte des noms, des adresses et des montants : rien de ce qui part à la lecture
 * ni de ce qui en revient ne passe dans une exception, celle d'une tâche de la file finissant dans
 * `dev\Error`.
 */
class ReadLib {

	const TREAT = 'proof.read';

	/**
	 * Le nom sous lequel s'écrit l'administration fiscale d'un paiement d'impôt : celui que portent ses
	 * prélèvements (« PRELEVEMENT B2B DGFIP »), qui le confirment (`confirmThirdPartyName()`) et par lequel
	 * un tiers déjà créé se reconnaît (`MatchLib::getThirdParty()`). Jamais de SIREN : le seul que la pièce
	 * imprime est celui de la structure qui paie.
	 */
	const TAX_AUTHORITY = 'DGFIP';

	/**
	 * Les noms qui désignent l'administration fiscale sur un certificat ou un avis de paiement. Liste fermée,
	 * comparée au nom lu entier : un autre nom (une trésorerie, une collectivité, le Trésor public d'un titre
	 * de recette, une société dont la raison sociale commence par l'un d'eux) laisse la pièce autre document.
	 */
	const TAX_AUTHORITY_NAMES = ['dgfip', 'direction générale des finances publiques', 'finances publiques', 'service des impôts des entreprises'];

	/** Les civilités qui précèdent le nom d'un cotisant, en minuscules et sans ponctuation (`getPersonKey()`). */
	const CIVILITIES = ['m', 'mr', 'mme', 'mlle', 'monsieur', 'madame', 'mademoiselle'];

	/**
	 * La valeur que chaque doute de `Proof::doubted` signale : une valeur gardée à la relance garde le sien.
	 */
	const DOUBTED_PROPERTY = [
		Proof::THIRD_PARTY => 'thirdPartyName',
		Proof::SIREN => 'siren',
		Proof::VAT_NUMBER => 'vatNumber',
		Proof::AMOUNT => 'amount',
		Proof::VAT => 'vatByRate',
		Proof::DATE => 'date',
		Proof::AMOUNT_DUE => 'amountDueForPayment',
		Proof::INSTALLMENTS => 'installments',
	];

	/**
	 * Chaque valeur lue, et la correction à la main qui la protège d'une relecture (R-08). Le tiers
	 * reconnu suit son nom lu (L2b) : corriger l'un fige les trois.
	 */
	const EDITED = [
		'thirdPartyName' => Proof::THIRD_PARTY,
		'thirdPartyNameDoubtful' => Proof::THIRD_PARTY,
		'siren' => Proof::THIRD_PARTY,
		'siret' => Proof::THIRD_PARTY,
		'vatNumber' => Proof::THIRD_PARTY,
		'direction' => Proof::DIRECTION,
		'nature' => Proof::NATURE,
		'number' => Proof::NUMBER,
		'date' => Proof::DATE,
		'dueDate' => Proof::DUE_DATE,
		'amount' => Proof::AMOUNT,
		'amountDueForPayment' => Proof::AMOUNT,
		'installments' => Proof::AMOUNT,
		'vatByRate' => Proof::VAT,
		'vatAutoLiquidation' => Proof::VAT,
		'currency' => Proof::CURRENCY,
		'paymentMethod' => Proof::PAYMENT_METHOD,
	];

	/**
	 * Met le justificatif en lecture, tout de suite ou dans `$minutes`. Toute poussée que l'offre laisse
	 * passer repasse d'abord `reading` à READING : une poussée arrivée entre le commit d'une lecture et la
	 * fin de sa tâche est perdue pour la file (`upsert()` ne réveille pas une tâche en cours), et c'est cet
	 * état que le cron `clean` rattrape.
	 *
	 * L'offre du moment de la poussée fait foi (AP-4) : sans elle, un justificatif jamais lu devient LOCKED
	 * sans tâche, ce qui est lu reste lu, et une lecture déjà en file va à son terme.
	 */
	public static function push(Proof $eProof, int $minutes = 0): void {

		$eProof->expects(['id', 'reading']);

		// Une ferme de formation garde ses justificatifs sans les envoyer à la lecture (arbitrage F4 du
		// chantier formations-compta), comme une structure de test du bac à sable : `reading` reste NULL,
		// l'état d'un justificatif jamais lu. La garde vit ici et non dans `acceptReading()`, parce que
		// les quatre appelants passent par cette méthode et que « Terminer » au dépôt appelle `doRead`
		// sans attendre de refus.
		$eStructure = \structure\Structure::getConnected();

		if(
			$eStructure->acceptRealService() === FALSE or
			$eStructure->acceptRealAccounting() === FALSE
		) {
			return;
		}

		if($eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ) === FALSE) {

			if(in_array($eProof['reading'], [NULL, Proof::LOCKED], TRUE)) {
				$eProof['reading'] = Proof::LOCKED;
				ProofLib::update($eProof, ['reading']);
			}

			return;

		}

		$eProof['reading'] = Proof::READING;

		ProofLib::update($eProof, ['reading']);

		\queue\QueueLib::push(
			\structure\Structure::getConnected()['id'],
			self::TREAT,
			$eProof['id'],
			runAt: ($minutes > 0) ? date('Y-m-d H:i:s', \Clock::shift('+'.$minutes.' minutes')) : NULL
		);

	}

	/**
	 * Une lecture demandée par la personne (« Terminer », plus tard « Relire ») ne repart pas à la lecture
	 * quand les pages sont celles déjà lues : elle serait payée deux fois pour le même résultat.
	 */
	public static function request(Proof $eProof): void {

		$eProof->expects(['id', 'reading', 'readHash']);

		if(
			in_array($eProof['reading'], [Proof::READ, Proof::UNREADABLE], TRUE) and
			$eProof['readHash'] === self::getHash(FileLib::getByProof($eProof))
		) {
			return;
		}

		self::push($eProof);

	}

	/**
	 * La lecture relancée par l'administration de Ouvretaferme (décidé le 2026-11-10) : elle part même sur
	 * les pages déjà lues, que `request()` laisse, et la lecture reçoit le texte déjà lu avec les pages
	 * (`read()`). La charge de la tâche le dit au consommateur, avec l'état de lecture
	 * d'avant, qu'il remet sans rien écrire si le justificatif est rapproché entre-temps, et la relecture
	 * garde les valeurs qu'elle ne rend pas (`write()`). Le refus se relit sous verrou, et lève
	 * `Proof::readAgain.<refus>`.
	 *
	 * La base de la structure est déjà ouverte, sans que la structure soit connectée : l'administrateur
	 * n'en est pas membre, d'où `$eStructure` au lieu de `Structure::getConnected()`.
	 */
	public static function pushAgain(\structure\Structure $eStructure, Proof $eProof): void {

		$eProof->expects(['id']);

		Proof::model()->beginTransaction();

			$eProofLocked = self::getForAgain($eProof, forUpdate: TRUE);

			$refusal = $eProofLocked->empty() ? 'status' : self::getAgainRefusal($eStructure, $eProofLocked);

			if($refusal !== NULL) {

				Proof::model()->commit();
				Proof::fail('readAgain.'.$refusal);

				return;

			}

			$readingBefore = $eProofLocked['reading'];

			$eProofLocked['reading'] = Proof::READING;

			ProofLib::update($eProofLocked, ['reading']);

		Proof::model()->commit();

		// Hors de la transaction, comme `push()` : une tâche perdue laisse le justificatif en lecture, que le
		// cron `clean` repousse (`rescue()`), sans la charge, donc en lecture ordinaire
		\queue\QueueLib::push($eStructure['id'], self::TREAT, $eProof['id'], payload: ['again' => TRUE, 'reading' => $readingBefore]);

	}

	/**
	 * Ce qui interdit à l'administration de relancer la lecture, ou NULL : une structure dont l'offre ou
	 * le type ferment la lecture (`push()`), une lecture déjà en cours, puis l'état du justificatif
	 * (`Proof::getReadAgainRefusal()`).
	 */
	public static function getAgainRefusal(\structure\Structure $eStructure, Proof $eProof): ?string {

		$eProof->expects(['reading']);

		if(
			$eStructure->acceptRealService() === FALSE or
			$eStructure->acceptRealAccounting() === FALSE or
			$eStructure->acceptFeature(\structure\Structure::FEATURE_PROOF_READ) === FALSE
		) {
			return 'service';
		}

		if($eProof['reading'] === Proof::READING) {
			return 'reading';
		}

		return $eProof->getReadAgainRefusal();

	}

	/**
	 * La première lecture d'un relevé de versements au registre, nature que seul le changement de lecture du
	 * 2026-12-10 rend : l'heure où la file de lecture a pris ce code, que `proof/configure/readAgain` prend sans
	 * before=. Sur tout le registre, quelle que soit la structure : l'heure est celle de la file. Une nature
	 * corrigée à la main en relevé de versements garde l'heure de sa lecture d'origine, que le registre ne
	 * distingue pas d'une lecture : elle se juge dans la base de sa structure, qui s'ouvre sans être connectée.
	 * Rend l'heure et le nombre de relevés plus anciens écartés, ou NULL sans aucun relevé lu.
	 *
	 * @return array{readAt: string, left: int}|null
	 */
	public static function getPayoutStatementFirst(array $bases): ?array {

		$cProofRegister = \company\ProofRegister::model()
			->select(['structure', 'proof', 'readAt'])
			->whereNature(\company\ProofRegister::PAYOUT_STATEMENT)
			->sort(['readAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$left = 0;

		foreach($cProofRegister as $eProofRegister) {

			$eStructure = \structure\StructureLib::getById($eProofRegister['structure']['id']);

			$eProof = ($eStructure->notEmpty() and \company\ProofRegisterLib::connect($eStructure, $bases)) ?
				Proof::model()
					->select(['edited'])
					->whereId($eProofRegister['proof'])
					->get() :
				new Proof();

			if($eProof->notEmpty() and $eProof['edited']->value(Proof::NATURE) === FALSE) {
				return ['readAt' => $eProofRegister['readAt'], 'left' => $left];
			}

			$left++;

		}

		return NULL;

	}

	/** Ce que lit le refus d'une relance (`getAgainRefusal()`), dans la base de la structure déjà ouverte. */
	public static function getForAgain(Proof $eProof, bool $forUpdate = FALSE): Proof {

		Proof::model()
			->select([
				'id', 'status', 'erasedAt', 'reading', 'number', 'date', 'fileName',
				'isAttached' => ProofLib::getAttachedOrAssetSql(),
				'declared' => ProofLib::getDeclaredSql(),
			])
			->whereId($eProof['id']);

		$eProofAgain = $forUpdate ? Proof::model()->getForUpdate() : Proof::model()->get();

		if($eProofAgain->notEmpty()) {
			ProofLib::fillDocumented(new \Collection([$eProofAgain]));
		}

		return $eProofAgain;

	}

	/**
	 * Rattrape, une fois par jour, les justificatifs restés en lecture dont la file ne fera plus rien
	 * seule. Deux cas, que l'état de la tâche distingue :
	 * - échouée, hors du consommateur (runner tué, `EXPIRE` dépassé, `QueueLib::release()`) : le
	 *   justificatif devient illisible, comme au dernier essai ;
	 * - absente, une poussée étant arrivée entre le commit d'une lecture et la fin de sa tâche : elle
	 *   est repoussée.
	 * Passé avant `TaskLib::cleanFailed()`, qui purge les tâches échouées depuis `QueueLib::DAYS`.
	 */
	public static function rescue(\structure\Structure $eStructure): void {

		$cProof = Proof::model()
			->select(['id', 'reading'])
			->whereReading(Proof::READING)
			->whereStatus('!=', Proof::DELETED)
			->whereErasedAt(NULL)
			->getCollection(index: 'id');

		if($cProof->empty()) {
			return;
		}

		$cTask = \queue\TaskLib::getByElements($eStructure['id'], self::TREAT, $cProof->getIds());

		foreach($cProof as $eProof) {

			if($cTask->offsetExists($eProof['id']) === FALSE) {
				\queue\QueueLib::push($eStructure['id'], self::TREAT, $eProof['id']);
				continue;
			}

			$eTask = $cTask[$eProof['id']];

			if($eTask['status'] !== \queue\Task::FAILED) {
				continue;
			}

			$eProof['reading'] = Proof::UNREADABLE;
			$eProof['readAt'] = \Clock::datetime();

			ProofLib::update($eProof, ['reading', 'readAt']);

		}

	}

	/**
	 * Le consommateur de la file. `$read`, `$facturx` et `$company` remplacent les appels extérieurs dans les
	 * tests : `$read(array $contents, ?string $textKept, \structure\Structure $eStructure, int $deadline): ?array`,
	 * comme `ReaderLib::read()`, `$facturx(string $pdf): ?string`, `$company(string $siren): ?string`.
	 *
	 * Sans lecture déclarée (`ReaderLib::exists()`), seul un Factur-X se relève : tout autre justificatif devient
	 * illisible à sa première lecture, sans lever ni repartir dans la file, et une relance de l'administration le
	 * rend à l'état qu'il avait, comme une relance refusée.
	 */
	public static function treatByTask(\queue\Task $eTask, ?\Closure $read = NULL, ?\Closure $facturx = NULL, ?\Closure $company = NULL): void {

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

		$eProof = Proof::model()
			->select(['id', 'status', 'reading', 'erasedAt', 'text', 'readHash'])
			->whereId($eTask['element'])
			->get();

		if(
			$eProof->empty() or
			$eProof['reading'] !== Proof::READING or
			$eProof['status'] === Proof::DELETED or
			$eProof['erasedAt'] !== NULL
		) {
			return;
		}

		$deadline = \Clock::timestamp() + ProofSetting::READ_DURATION;

		$read ??= ReaderLib::exists() ? ReaderLib::read(...) : NULL;
		$facturx ??= fn(string $pdf) => \invoicing\FacturxLib::read($pdf);
		$company ??= fn(string $siren) => \structure\StructureLib::getSirenName($siren, brand: TRUE);

		// Seule une relance de l'administration porte une charge (`pushAgain()`) : une lecture poussée par la
		// structure ou par le cron n'en a pas, et repart des pages
		$again = (($eTask['payload']['again'] ?? FALSE) === TRUE);

		$cFile = FileLib::getByProof($eProof);
		$hash = self::getHash($cFile);

		// Le texte gardé ne vaut que pour les pages qu'une lecture réussie a lues : `write()` n'écrit le texte
		// que d'une lecture qui en rend, et un justificatif illisible peut garder celui de pages retirées
		$textKept = (
			$again and
			$eTask['payload']['reading'] === Proof::READ and
			$eProof['readHash'] === $hash
		) ? $eProof['text'] : NULL;

		try {
			$reading = self::read($cFile, $read, $facturx, $eStructure, $deadline, $textKept);
		} catch(\Throwable $exception) {

			if($eTask['tries'] + 1 < \queue\QueueLib::TRIES) {
				throw new \Exception('Proof reading failed ('.get_class($exception).')');
			}

			// Un fichier qui fait lever la lecture à chaque essai ne repart jamais seul : il devient illisible
			// et se rattache à la main (R-10)
			$reading = NULL;

		}

		$values = ($reading === NULL or $reading['values'] === NULL) ? NULL : self::normalize($reading['values'], $eStructure);

		// L'annuaire s'appelle avant la transaction, comme la lecture : il attend jusqu'à trois secondes
		$nameOfficial = ($values === NULL or $reading['values']['structured']) ? NULL : self::getNameOfficial($values, $company);

		// Ouverte après la lecture, qui peut durer des minutes, et fermée avant de rendre la
		// main : le lanceur annule toute transaction laissée ouverte, l'écriture du dernier essai comprise
		Proof::model()->beginTransaction();

		try {

			// Une relance garde les valeurs que la relecture ne rend pas (`write()`) : elle les lit d'abord
			$eProofLocked = Proof::model()
				->select(array_values(array_unique(array_merge(
					['id', 'fileName', 'status', 'reading', 'edited', 'nature', 'amount', 'amountDueForPayment', 'vatByRate', 'createdAt'],
					$again ? [...array_keys(self::EDITED), 'associate', 'doubted'] : []
				))))
				->whereId($eProof['id'])
				->getForUpdate();

			if(
				$eProofLocked['reading'] !== Proof::READING or
				$eProofLocked['status'] === Proof::DELETED
			) {
				Proof::model()->commit();
				return;
			}

			// Rapproché, cité ou porté par une écriture depuis la relance de l'administration, le justificatif
			// reprend l'état de lecture qu'il avait, et rien de ce qui a été lu ne s'écrit. Une relance sans
			// lecture déclarée, qui n'a pas relevé de Factur-X, fait de même : elle n'a rien relu
			if(
				$again and
				(
					($read === NULL and $reading === NULL) or
					self::getForAgain($eProof, forUpdate: TRUE)->getReadAgainRefusal() !== NULL
				)
			) {

				$eProofLocked['reading'] = $eTask['payload']['reading'];
				ProofLib::update($eProofLocked, ['reading']);

				Proof::model()->commit();
				return;

			}

			// Une page ajoutée ou retirée pendant la lecture a poussé une tâche que la file a absorbée dans
			// celle-ci : la lecture repart sur les pages d'aujourd'hui plutôt que d'écrire celles d'hier
			if(self::getHash(FileLib::getByProof($eProof)) !== $hash) {
				Proof::model()->commit();
				throw new \queue\TaskPostponed('Proof files changed during the reading', minutes: 1);
			}

			$valuesRead = self::write($eProofLocked, $eStructure, $reading, $values, $nameOfficial, $hash, $again);

		} catch(\queue\TaskPostponed $exception) {
			throw $exception;
		} catch(\Throwable $exception) {
			Proof::model()->rollBack();
			// Le message d'une erreur SQL peut citer les valeurs lues, et il finirait dans les erreurs de la tâche
			throw new \Exception('Proof reading write failed ('.get_class($exception).')');
		}

		Proof::model()->commit();

		// Hors de la transaction : un registre qui lève ne doit pas faire relire le justificatif par la
		// file, et la passe horaire réécrit la ligne dans l'heure, sans les valeurs lues que seul ce
		// moment connaît. Le message ne se journalise pas, il peut citer ces valeurs.
		try {
			\company\ProofRegisterLib::read($eStructure, $eProof['id'], $valuesRead);
		} catch(\Throwable $exception) {
			trigger_error('Proof register not written for proof #'.$eProof['id'].' of structure #'.$eStructure['id'].' ('.get_class($exception).')', E_USER_WARNING);
		}

	}

	/**
	 * Écrit ce que la lecture a rendu, et rend les valeurs lues avant que les corrections à la main de
	 * l'utilisateur ne les écartent, `NULL` pour un justificatif illisible : le registre compare la
	 * lecture à ce que le justificatif porte aujourd'hui (R-140). Un justificatif illisible garde ce
	 * qu'une lecture précédente avait relevé : une page changée qui fait échouer la relecture ne doit
	 * pas effacer des valeurs que l'utilisateur a peut-être déjà vérifiées.
	 *
	 * Une valeur que rien ne confirme ne s'écrit pas, et se signale (`ReaderLib::secure()`) : seul un Factur-X, dont
	 * les valeurs viennent du XML et non d'une image, s'écrit tel quel.
	 *
	 * Une relance de l'administration (`pushAgain()`, `$again`) ne fait perdre aucune valeur lue : ce que la
	 * relecture ne rend pas garde la valeur d'avant, et une valeur rendue remplace l'ancienne (`getKept()`).
	 */
	private static function write(Proof $eProof, \structure\Structure $eStructure, ?array $reading, ?array $values, ?string $nameOfficial, string $hash, bool $again = FALSE): ?array {

		$eProof['readAt'] = \Clock::datetime();
		$eProof['readHash'] = $hash;

		$properties = ['reading', 'readAt', 'readHash'];

		if($reading !== NULL and $reading['text'] !== NULL) {
			$eProof['text'] = $reading['text'];
			$properties[] = 'text';
		}

		if($values === NULL) {

			$eProof['reading'] = Proof::UNREADABLE;
			ProofLib::update($eProof, $properties);

			return NULL;

		}

		$eProof['reading'] = Proof::READ;

		if($reading['values']['structured']) {
			$valuesSecured = $values + ['thirdPartyNameDoubtful' => NULL];
			$doubts = [];
		} else {
			// Sans toucher à `$values` : le registre garde ce que la lecture a rendu, comme pour tout refus de
			// `ReaderLib::secure()`
			[$valuesSecured, $doubts] = ReaderLib::secure($values, $reading['text'], self::getWitnesses($eProof), $nameOfficial, \Clock::date(), substr($eProof['createdAt'], 0, 10));
		}

		// L'acompte lu ne s'écrit pas : il ne sert qu'à prouver le reste à régler
		unset($valuesSecured['downPayment']);

		$propertiesKept = $again ? self::getKept($eProof, $valuesSecured) : [];

		// Une valeur gardée garde son doute d'avant, et ne prend pas celui de la relecture qu'elle ne suit pas
		if($propertiesKept !== []) {
			$doubts = array_values(array_filter(
				array_keys(self::DOUBTED_PROPERTY),
				fn(int $doubt) => in_array(self::DOUBTED_PROPERTY[$doubt], $propertiesKept) ? $eProof['doubted']->value($doubt) : in_array($doubt, $doubts)
			));
		}

		// Un doute ne survit pas à sa correction à la main, que la lecture ne réécrit pas
		$eProof['doubted'] = new \Set(array_filter($doubts, fn(int $doubt) => $eProof['edited']->value(Proof::DOUBTED_EDITED[$doubt]) === FALSE));
		$properties[] = 'doubted';

		foreach($valuesSecured as $property => $value) {

			if($eProof['edited']->value(self::EDITED[$property])) {
				continue;
			}

			if(in_array($property, $propertiesKept)) {
				continue;
			}

			// Une nature lue ne retourne pas un montant ou une TVA corrigés à la main : elle ne s'écrit
			// pas, comme celle d'une facture électronique liée (`ProofLib::isSignEdited()`)
			if($property === 'nature' and $value !== NULL and ProofLib::isSignEdited($eProof, $value)) {
				continue;
			}

			$eProof[$property] = $value;
			$properties[] = $property;

		}

		if($eProof['edited']->value(Proof::THIRD_PARTY) === FALSE) {
			$eProof['thirdParty'] = MatchLib::getThirdParty($eProof, $eStructure);
			$properties[] = 'thirdParty';
		}

		// L'associé se relit à chaque lecture, sur la nature qu'elle laisse : une nature corrigée, ou un
		// cotisant qui ne désigne plus personne, le retire. Une relance qui ne rend aucun cotisant garde celui
		// d'avant, comme toute valeur qu'elle ne rend pas
		if($again === FALSE or $eProof->isSocialContribution() === FALSE or $reading['values']['buyer'] !== NULL) {
			$eProof['associate'] = $eProof->isSocialContribution() ? self::getAssociateByBuyer($reading['values']['buyer']) : new \thirdParty\ThirdParty();
			$properties[] = 'associate';
		}

		// Une nature corrigée à la main survit à la relecture, qui rend alors des montants au signe
		// de la nature qu'elle a lue
		$properties = array_values(array_unique(array_merge($properties, ProofLib::prepareSign($eProof))));

		ProofLib::update($eProof, $properties);

		return $values;

	}

	/**
	 * Les propriétés qu'une relance garde (décidé le 2026-12-11) : celles qu'elle ne rend pas et que la lecture
	 * d'avant avait rendues. Deux groupes se gardent ou se remplacent d'un bloc, parce que `ReaderLib::secure()` les
	 * confirme ensemble : le tiers, rendu dès qu'un nom confirmé, un SIREN, un SIRET ou un numéro de TVA l'est,
	 * le nom douteux n'écrivant rien ; et les montants, rendus avec le total, une TVA ou un reste à régler
	 * d'hier ne valant pas sous le total d'aujourd'hui. Une propriété hors de la nature relue
	 * (`Proof::getPropertiesOutsideNature()`) ne se garde pas : la nature dit qu'elle n'a rien à porter.
	 */
	private static function getKept(Proof $eProof, array $values): array {

		$nature = $eProof['edited']->value(Proof::NATURE) ? $eProof['nature'] : $values['nature'];
		$propertiesOutside = Proof::getPropertiesOutsideNature($nature);

		$groups = [
			['thirdPartyName', 'thirdPartyNameDoubtful', 'siren', 'siret', 'vatNumber'],
			['amount', 'amountDueForPayment', 'installments', 'vatByRate', 'vatAutoLiquidation'],
		];

		$propertiesKept = [];

		foreach($values as $property => $value) {

			$group = array_find($groups, fn(array $group) => in_array($property, $group)) ?? [$property];

			$isRead = match($group[0]) {
				'thirdPartyName' => array_any(['thirdPartyName', 'siren', 'siret', 'vatNumber'], fn(string $member) => self::isRead($values[$member])),
				'amount' => self::isRead($values['amount']),
				default => self::isRead($value),
			};

			$isOutside = (
				in_array($property, $propertiesOutside) or
				($group[0] === 'thirdPartyName' and in_array('thirdParty', $propertiesOutside))
			);

			// Un bloc gardé l'est en entier, membres vides compris : un membre rendu seul sous un total ou un tiers
			// d'hier ferait un état qu'aucune lecture n'écrit. Une valeur lue sans être écrite, faute de
			// confirmation, n'a laissé que son doute, qui se garde aussi
			if(
				$isRead === FALSE and
				$isOutside === FALSE and
				(
					array_any($group, fn(string $member) => self::isRead($eProof[$member])) or
					array_any(array_keys(self::DOUBTED_PROPERTY), fn(int $doubt) => (in_array(self::DOUBTED_PROPERTY[$doubt], $group) and $eProof['doubted']->value($doubt)))
				)
			) {
				$propertiesKept[] = $property;
			}

		}

		return $propertiesKept;

	}

	/**
	 * Une valeur que la lecture a rendue : ni `NULL`, ni une liste vide (taux de TVA, échéances), ni `FALSE`,
	 * que l'autoliquidation porte par défaut sans que rien ne l'ait lue.
	 */
	private static function isRead(mixed $value): bool {
		return ($value !== NULL and $value !== [] and $value !== FALSE);
	}

	/**
	 * Lit les pages du justificatif, `NULL` quand rien n'en sort. Rend le texte lu, pour la recherche,
	 * et les valeurs du document, `NULL` quand rien ne s'en lit (R-10). Un Factur-X se lit dans son XML ;
	 * tout autre justificatif passe à `$read` (`ReaderLib::read()`), et ne se lit pas sans lui.
	 *
	 * @return array{text: ?string, values: ?array}|null
	 */
	public static function read(\Collection $cFile, ?\Closure $read, \Closure $facturx, \structure\Structure $eStructure, int $deadline, ?string $textKept = NULL): ?array {

		$cFileStored = $cFile->find(fn(File $eFile) => $eFile['hash'] !== NULL);

		if($cFileStored->empty()) {
			return NULL;
		}

		$contents = [];

		foreach($cFileStored as $eFile) {
			$contents[] = [FileLib::getContent($eFile), $eFile->getMimeType()];
		}

		if(count($contents) === 1 and $contents[0][1] === 'application/pdf') {

			$values = self::readFacturx($contents[0][0], $facturx);

			if($values !== NULL) {
				return ['text' => $values['text'], 'values' => $values];
			}

		}

		if($read === NULL) {
			return NULL;
		}

		return $read($contents, $textKept, $eStructure, $deadline);

	}

	/**
	 * Le justificatif se lit dans le XML de son Factur-X (`read()`), dont les valeurs s'écrivent telles
	 * quelles. `NULL` quand le fichier n'est plus sur le disque et que rien ne permet de le dire.
	 */
	public static function isFacturx(\Collection $cFile): ?bool {

		$cFileStored = $cFile->find(fn(File $eFile) => $eFile['hash'] !== NULL);

		if($cFileStored->empty()) {
			return NULL;
		}

		if($cFileStored->count() !== 1 or $cFileStored->first()->getMimeType() !== 'application/pdf') {
			return FALSE;
		}

		$content = FileLib::getContent($cFileStored->first());

		if($content === NULL) {
			return NULL;
		}

		return (self::readFacturx($content, fn(string $pdf) => \invoicing\FacturxLib::read($pdf)) !== NULL);

	}

	/**
	 * La période d'achat que disent les Factur-X rattachés à un groupe d'écritures, en `[début, fin]`, ou `NULL`.
	 * La clôture la reprend sur la ligne de report qu'une structure saisit (`financialYear\ClosingDeferralLib::getManualRows()`).
	 *
	 * Les justificatifs lus sont ceux qui justifient le groupe, par les chemins de `OperationLib::getHashesWithProof()` :
	 * rattachés au groupe, à l'opération bancaire dont il est issu ou que sa ligne de caisse rapproche, ou à cette ligne
	 * de caisse.
	 *
	 * Seul un Factur-X donne une période, relue dans le PDF gardé : un PDF simple, une photo ou plusieurs fichiers n'en
	 * donnent aucune, et rien ne part à la lecture (décidé le 2026-12-06). Un justificatif qui porte une facture
	 * électronique reçue ne compte pas, et un groupe issu d'une facture reçue n'en prend aucune : la facture se reporte
	 * elle-même, ligne par ligne (`ClosingDeferralLib::getSupplierInvoices()`). Des justificatifs qui disent des
	 * périodes différentes n'en donnent aucune : aucun ne dit laquelle vaut pour l'écriture.
	 *
	 * La relecture se fait pendant la requête : elle se borne à `ProofSetting::FACTURX_PERIOD_TIMEOUT` secondes, et un
	 * PDF qui la retient au-delà ne donne pas de période.
	 *
	 * `$facturx(string $pdf): ?string` remplace l'outil Factur-X dans les tests, comme pour `treatByTask()`.
	 */
	public static function getPeriodByHash(string $hash, ?\Closure $facturx = NULL): ?array {

		if(\invoicing\Invoicing::model()->whereAccountingHash($hash)->exists()) {
			return NULL;
		}

		// Par `OperationCashflow.operation`, indexé, comme dans `OperationLib::getHashesWithProof()`
		$cashflowIds = array_merge(
			\journal\OperationCashflow::model()
				->whereOperation('IN', new \journal\OperationModel()->select('id')->whereHash($hash)->getSql())
				->getColumn('cashflow')
				->getIds(),
			\bank\Reconciliation::model()
				->whereSource(\bank\Reconciliation::CASH)
				->whereAccountingHash($hash)
				->getColumn('cashflow')
				->getIds()
		);

		$cashIds = \cash\Cash::model()
			->whereAccountingHash($hash)
			->getColumn('id');

		$justifies = [new OperationModel()->whereProof(new \Sql('m1.id'))->whereHash($hash)->existsSql()];

		if($cashflowIds !== []) {
			$justifies[] = new CashflowModel()->whereProof(new \Sql('m1.id'))->whereCashflow('IN', $cashflowIds)->existsSql();
		}

		if($cashIds !== []) {
			$justifies[] = new CashModel()->whereProof(new \Sql('m1.id'))->whereCash('IN', $cashIds)->existsSql();
		}

		$proofIds = Proof::model()
			->whereStatus(Proof::ACTIVE)
			->whereInvoicing(NULL)
			->where(new \Sql('('.implode(' OR ', $justifies).')', 'bool'))
			->getColumn('id');

		if($proofIds === []) {
			return NULL;
		}

		$facturx ??= fn(string $pdf) => \invoicing\FacturxLib::read($pdf, ProofSetting::FACTURX_PERIOD_TIMEOUT);

		$cFileByProof = FileLib::getByProofs($proofIds);

		$periods = [];

		foreach($proofIds as $proofId) {

			if($cFileByProof->offsetExists($proofId) === FALSE) {
				continue;
			}

			$cFileStored = $cFileByProof[$proofId]->find(fn(File $eFile) => $eFile['hash'] !== NULL);

			if($cFileStored->count() !== 1 or $cFileStored->first()->getMimeType() !== 'application/pdf') {
				continue;
			}

			$content = FileLib::getContent($cFileStored->first());
			$period = ($content === NULL) ? NULL : self::getFacturxPeriod($content, $facturx);

			if($period !== NULL) {
				$periods[implode('/', $period)] = $period;
			}

		}

		return (count($periods) === 1) ? array_first($periods) : NULL;

	}

	/**
	 * La période d'un Factur-X, ou `NULL` pour un PDF qui n'en est pas un. Chaque ligne porte la sienne (BG-26), ou celle
	 * de la facture (BG-14) quand elle n'en porte pas, comme pour une facture électronique reçue
	 * (`ClosingDeferralLib::getSupplierInvoices()`) ; quand les lignes en disent plusieurs, la ligne de report n'en porte
	 * qu'une, et la facture garde la sienne, ou aucune (décidé le 2026-12-06). Une ligne sans période relève de celle
	 * de la facture : si celle-ci diffère de la période d'une autre ligne, les lignes n'en disent pas une seule, et la
	 * facture l'emporte (décidé le 2026-12-07).
	 */
	private static function getFacturxPeriod(string $pdf, \Closure $facturx): ?array {

		try {
			$xml = $facturx($pdf);
		} catch(\Throwable) {
			return NULL;
		}

		$cii = ($xml === NULL) ? NULL : \invoicing\CiiReadLib::read($xml);

		if($cii === NULL) {
			return NULL;
		}

		$periodsLine = [];

		foreach($cii['lines'] as $line) {

			$period = $line['period'] ?? $cii['invoicePeriod'];

			if($period !== NULL) {
				$periodsLine[implode('/', $period)] = $period;
			}

		}

		return (count($periodsLine) === 1) ? array_first($periodsLine) : $cii['invoicePeriod'];

	}

	/**
	 * Le XML d'un Factur-X, lu sans modèle. Un PDF dont l'outil ne tire rien, ou un XML qui n'est pas
	 * une facture, part à la lecture : ce PDF reste lisible comme un autre.
	 */
	private static function readFacturx(string $pdf, \Closure $facturx): ?array {

		try {
			$xml = $facturx($pdf);
		} catch(\Throwable) {
			return NULL;
		}

		if($xml === NULL) {
			return NULL;
		}

		$cii = \invoicing\CiiReadLib::read($xml);

		if($cii === NULL) {
			return NULL;
		}

		return [
			'nature' => ProofLib::getNatureByType($cii['type'], $cii['amount']),
			'seller' => [
				'name' => $cii['thirdPartyName'],
				'siren' => $cii['siren'],
				'vatNumber' => $cii['vatNumber'],
			],
			'buyer' => NULL,
			'number' => $cii['number'],
			'date' => $cii['date'],
			'dueDate' => $cii['dueDate'],
			'amount' => $cii['amount'],
			// Le CII lu ne relève que le total TTC (`CiiReadLib::read()`) : un Factur-X n'a pas de reste à régler
			'downPayment' => NULL,
			'amountDueForPayment' => NULL,
			'installments' => [],
			'vatByRate' => $cii['vatByRate'],
			'autoLiquidation' => $cii['autoLiquidation'],
			'currency' => $cii['currency'],
			'paymentMethod' => ($cii['paymentMeans'] === NULL) ? NULL : self::getPaymentMethodByFqn(\invoicing\InvoicingSetting::PAYMENT_MEANS_METHODS[$cii['paymentMeans']] ?? NULL),
			'text' => $cii['text'],
			'structured' => TRUE,
		];

	}

	/**
	 * Les valeurs à écrire, chacune bornée par sa colonne : une valeur hors bornes vaut `NULL` plutôt
	 * que de faire lever l'écriture, que la file retenterait cinq fois pour le même résultat.
	 *
	 * Le sens se décide sur le vendeur et non sur celui qui a rédigé la pièce, une auto-facture étant
	 * rédigée par l'acheteur (L3-32) : la structure qui vend fait une vente, dont le tiers est l'acheteur ;
	 * sinon c'est un achat, dont le tiers est le vendeur.
	 *
	 * Un retrait ou une remise d'espèces, ou une remise de chèques, n'a ni tiers, la banque n'y vendant rien, ni TVA, ni échéance, ni
	 * mode de règlement (`Proof::isCashMovement()`) : la lecture n'en écrit aucun, quoi que le modèle rende.
	 *
	 * Un avis de versement est une recette dont le tiers est l'organisme qui verse, rendu en vendeur, sans
	 * TVA, ni échéance, ni mode de règlement (`Proof::isPaymentNotice()`). Au moindre doute il reste un autre
	 * document, comme avant que la nature n'existe : la structure doit y être nommée bénéficiaire, et non
	 * celle qui verse, et le montant et la date doivent s'y lire, sans quoi rien ne le rapprocherait. Son
	 * montant est celui versé sur le compte, que `ReaderLib::secure()` confirme ensuite.
	 *
	 * Un appel de cotisations sociales est une charge dont le tiers est l'organisme qui appelle, rendu en
	 * vendeur, sans TVA ni autoliquidation (`Proof::isSocialContribution()`). Au moindre doute il reste un
	 * autre document : l'organisme doit y être nommé, et non la structure, et le montant et la date doivent
	 * s'y lire.
	 *
	 * Un échéancier est une charge dont le tiers est le fournisseur, rendu en vendeur, sans TVA, ni reste à
	 * régler, ni échéance unique (`Proof::isPaymentSchedule()`). Au moindre doute il reste un autre document,
	 * sous les mêmes conditions que l'appel de cotisations. Seules ces deux natures gardent les échéances
	 * lues (`Proof::hasInstallmentsNature()`), que `ReaderLib::secure()` confirme ensuite.
	 *
	 * Un paiement d'impôt est une charge dont le tiers est l'administration fiscale, sans TVA ni reste à
	 * régler (`Proof::isTaxPayment()`) : son échéance est la date du prélèvement, et son numéro la référence de
	 * la déclaration. Au moindre doute il reste un autre document : le vendeur lu doit être nommé par l'un des
	 * noms de l'administration fiscale (`TAX_AUTHORITY_NAMES`), et le montant et la date doivent s'y lire. Il
	 * s'écrit alors sous le nom de ses prélèvements (`TAX_AUTHORITY`), sans SIREN ni numéro de TVA.
	 *
	 * Une relance est une charge dont le tiers est le fournisseur qui réclame, rendu en vendeur, sans échéance,
	 * TVA, ni reste à régler, qui sont ceux de la facture relancée (`Proof::isReminder()`). Son numéro est
	 * celui de la facture relancée, et son montant le total qu'elle demande, frais de recouvrement compris. Au
	 * moindre doute elle reste un autre document, sous les mêmes conditions que l'appel de cotisations.
	 *
	 * Un relevé de versements est une recette dont le tiers est la plateforme qui reverse, rendue en vendeur,
	 * sans TVA, ni échéance, ni mode de règlement (`Proof::isPayoutStatement()`). Au moindre doute il reste un
	 * autre document, sous les mêmes conditions que l'appel de cotisations. Son montant est le brut des
	 * paiements, et la part retenue comme le versé restent pour que `ReaderLib::secure()` les confirme.
	 *
	 * Un bulletin de paie est une charge dont le tiers est le salarié, rendu en vendeur par son seul nom, sans
	 * SIREN ni numéro de TVA, sans TVA, échéance ni mode de règlement (`Proof::isPayslip()`). Au moindre doute
	 * il reste un autre document, sous les mêmes conditions que l'appel de cotisations. Son montant est le
	 * brut, et le net payé reste pour que `ReaderLib::secure()` le confirme.
	 */
	public static function normalize(array $values, \structure\Structure $eStructure): array {

		if(
			$values['nature'] === Proof::PAYMENT_NOTICE and
			(
				$values['buyer'] === NULL or
				self::isStructure($values['buyer'], $eStructure) === FALSE or
				($values['seller'] !== NULL and self::isStructure($values['seller'], $eStructure)) or
				$values['amount'] === NULL or
				$values['date'] === NULL
			)
		) {
			$values['nature'] = Proof::OTHER;
		}

		if(
			$values['nature'] === Proof::SOCIAL_CONTRIBUTION and
			(
				$values['seller'] === NULL or
				$values['seller']['name'] === NULL or
				self::isStructure($values['seller'], $eStructure) or
				$values['amount'] === NULL or
				$values['date'] === NULL
			)
		) {
			$values['nature'] = Proof::OTHER;
		}

		if($values['nature'] === Proof::SOCIAL_CONTRIBUTION) {
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
		}

		if(
			$values['nature'] === Proof::PAYMENT_SCHEDULE and
			(
				$values['seller'] === NULL or
				$values['seller']['name'] === NULL or
				self::isStructure($values['seller'], $eStructure) or
				$values['amount'] === NULL or
				$values['date'] === NULL
			)
		) {
			$values['nature'] = Proof::OTHER;
		}

		if($values['nature'] === Proof::PAYMENT_SCHEDULE) {
			$values['dueDate'] = NULL;
			$values['downPayment'] = NULL;
			$values['amountDueForPayment'] = NULL;
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
		}

		if(
			$values['nature'] === Proof::TAX_PAYMENT and
			(
				$values['seller'] === NULL or
				self::isTaxAuthority($values['seller']['name']) === FALSE or
				$values['amount'] === NULL or
				$values['date'] === NULL
			)
		) {
			$values['nature'] = Proof::OTHER;
		}

		if($values['nature'] === Proof::TAX_PAYMENT) {
			$values['seller'] = ['name' => self::TAX_AUTHORITY, 'siren' => NULL, 'vatNumber' => NULL];
			$values['downPayment'] = NULL;
			$values['amountDueForPayment'] = NULL;
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
		}

		if(
			$values['nature'] === Proof::REMINDER and
			(
				$values['seller'] === NULL or
				$values['seller']['name'] === NULL or
				self::isStructure($values['seller'], $eStructure) or
				$values['amount'] === NULL or
				$values['date'] === NULL
			)
		) {
			$values['nature'] = Proof::OTHER;
		}

		if($values['nature'] === Proof::REMINDER) {
			$values['dueDate'] = NULL;
			$values['downPayment'] = NULL;
			$values['amountDueForPayment'] = NULL;
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
		}

		if(
			$values['nature'] === Proof::PAYOUT_STATEMENT and
			(
				$values['seller'] === NULL or
				$values['seller']['name'] === NULL or
				self::isStructure($values['seller'], $eStructure) or
				$values['amount'] === NULL or
				$values['date'] === NULL
			)
		) {
			$values['nature'] = Proof::OTHER;
		}

		if(
			$values['nature'] === Proof::PAYSLIP and
			(
				$values['seller'] === NULL or
				$values['seller']['name'] === NULL or
				self::isStructure($values['seller'], $eStructure) or
				$values['amount'] === NULL or
				$values['date'] === NULL
			)
		) {
			$values['nature'] = Proof::OTHER;
		}

		// Le salarié n'a ni SIREN ni numéro de TVA : un numéro lu à sa place serait un identifiant personnel
		if($values['nature'] === Proof::PAYSLIP) {
			$values['seller']['siren'] = NULL;
			$values['seller']['vatNumber'] = NULL;
			$values['dueDate'] = NULL;
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
			$values['paymentMethod'] = NULL;
		}

		$isPaymentNotice = ($values['nature'] === Proof::PAYMENT_NOTICE);
		$isPayoutStatement = ($values['nature'] === Proof::PAYOUT_STATEMENT);

		// La part retenue et le versé restent : ils prouvent le montant versé
		// (`ReaderLib::secure()`)
		if($isPaymentNotice or $isPayoutStatement) {
			$values['dueDate'] = NULL;
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
			$values['paymentMethod'] = NULL;
		}

		if(Proof::isCashMovementNature($values['nature'])) {
			$values['seller'] = NULL;
			$values['buyer'] = NULL;
			$values['dueDate'] = NULL;
			$values['downPayment'] = NULL;
			$values['amountDueForPayment'] = NULL;
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
			$values['paymentMethod'] = NULL;
		}

		// Un relevé bancaire n'a ni tiers, ni montant : ses mouvements partent dans les imports de la banque, qui les
		// relisent (`BankStatementLib::send()`), et un solde n'est le montant de rien
		if($values['nature'] === Proof::BANK_STATEMENT) {
			$values['seller'] = NULL;
			$values['buyer'] = NULL;
			$values['dueDate'] = NULL;
			$values['amount'] = NULL;
			$values['downPayment'] = NULL;
			$values['amountDueForPayment'] = NULL;
			$values['vatByRate'] = NULL;
			$values['autoLiquidation'] = NULL;
			$values['paymentMethod'] = NULL;
		}

		$isSale = ($values['seller'] !== NULL and self::isStructure($values['seller'], $eStructure));
		$party = $isSale ? $values['buyer'] : $values['seller'];

		return [
			'direction' => ($isSale or $isPaymentNotice or $isPayoutStatement) ? Proof::OUT : Proof::IN,
			'nature' => $values['nature'],
			'thirdPartyName' => self::getText($party['name'] ?? NULL, 'thirdPartyName'),
			'siren' => self::getSiren($party['siren'] ?? NULL),
			'siret' => self::getSiret($party['siren'] ?? NULL),
			'vatNumber' => self::getVatNumber($party['vatNumber'] ?? NULL),
			'number' => self::getText($values['number'], 'number'),
			'date' => self::getDate($values['date']),
			'dueDate' => self::getDate($values['dueDate']),
			'amount' => ProofLib::normalizeAmount($values['amount']),
			'downPayment' => ProofLib::normalizeAmount($values['downPayment']),
			'amountDueForPayment' => ProofLib::normalizeAmount($values['amountDueForPayment']),
			'installments' => (Proof::hasInstallmentsNature($values['nature']) and $values['installments'] !== []) ? array_map(fn(array $installment) => [
				'date' => self::getDate($installment['date']),
				'amount' => ProofLib::normalizeAmount($installment['amount']),
			], $values['installments']) : NULL,
			'vatByRate' => ProofLib::normalizeVatByRate($values['vatByRate']),
			'vatAutoLiquidation' => self::isAutoLiquidation($values['autoLiquidation'], self::getDate($values['date']), $isSale ? NULL : $values['seller'], $eStructure),
			'currency' => ProofLib::normalizeCurrency($values['currency']),
			'paymentMethod' => $values['paymentMethod'],
		];

	}

	/**
	 * Un numéro à clé fausse ne s'écrit pas : le SIREN (`TaxReturnLib::checkSirenKey()`), le SIRET
	 * (`TaxReturnLib::checkSiretKey()`), qui emporte le SIREN qu'il préfixe, et le numéro de TVA français,
	 * qui porte sa clé et celle de son SIREN (`getSirenByVatNumber()`). Un numéro de TVA étranger n'a pas de
	 * clé que l'on sache vérifier. Deux numéros justes qui ne désignent pas la même entreprise se
	 * contredisent, et aucun ne s'écrit.
	 *
	 * @return array{0: array, 1: int[]}
	 */
	public static function secureNumbers(array $values): array {

		$doubts = [];

		if(
			($values['siret'] !== NULL and \taxReturn\TaxReturnLib::checkSiretKey($values['siret']) === FALSE) or
			($values['siren'] !== NULL and \taxReturn\TaxReturnLib::checkSirenKey($values['siren']) === FALSE)
		) {
			$values['siren'] = NULL;
			$values['siret'] = NULL;
			$doubts[] = Proof::SIREN;
		}

		if($values['vatNumber'] !== NULL and str_starts_with($values['vatNumber'], 'FR')) {

			$sirenByVatNumber = self::getSirenByVatNumber($values['vatNumber']);

			if($sirenByVatNumber === NULL) {
				$values['vatNumber'] = NULL;
				$doubts[] = Proof::VAT_NUMBER;
			} else if($values['siren'] !== NULL and $values['siren'] !== $sirenByVatNumber) {
				$values['siren'] = NULL;
				$values['siret'] = NULL;
				$values['vatNumber'] = NULL;
				$doubts[] = Proof::SIREN;
				$doubts[] = Proof::VAT_NUMBER;
			}

		}

		return [$values, $doubts];

	}

	/**
	 * Le nom que l'annuaire des entreprises donne au SIREN sûr de la lecture, après le contrôle des clés
	 * (`secureNumbers()`). `NULL` sans SIREN sûr, ou quand l'annuaire ne répond pas : le nom lu se juge
	 * alors comme les autres.
	 */
	public static function getNameOfficial(array $values, \Closure $company): ?string {

		[$values] = self::secureNumbers($values);

		$siren = $values['siren'] ?? self::getSirenByVatNumber($values['vatNumber']);

		if($siren === NULL) {
			return NULL;
		}

		return self::getText($company($siren), 'thirdPartyName');

	}

	/**
	 * Ce qui peut confirmer une valeur lue : le nom du fichier déposé et les libellés des opérations
	 * bancaires et des lignes de caisse rattachées ou proposées (`labels`), et les montants des seules
	 * rattachées (`amounts`), une proposition se faisant sur le montant lu.
	 *
	 * @return array{labels: array<?string>, amounts: float[]}
	 */
	public static function getWitnesses(Proof $eProof): array {

		$eProof->expects(['id', 'fileName']);

		$labels = [$eProof['fileName']];
		$amounts = [];

		$cashflowsAttached = Cashflow::model()
			->whereProof($eProof)
			->getColumn('cashflow')
			->getIds();

		$cashflows = array_merge($cashflowsAttached, Suggestion::model()
			->whereProof($eProof)
			->whereSource(Suggestion::CASHFLOW)
			->whereStatus(Suggestion::PROPOSED)
			->getColumn('cashflow')
			->getIds());

		if($cashflows !== []) {

			$cCashflow = \bank\Cashflow::model()
				->select(['id', 'memo', 'name', 'amount'])
				->whereId('IN', $cashflows)
				->getCollection();

			foreach($cCashflow as $eCashflow) {

				$labels[] = $eCashflow['memo'];
				$labels[] = $eCashflow['name'];

				if(in_array($eCashflow['id'], $cashflowsAttached)) {
					$amounts[] = abs($eCashflow['amount']);
				}

			}

		}

		$cashAttached = Cash::model()
			->whereProof($eProof)
			->getColumn('cash')
			->getIds();

		$cash = array_merge($cashAttached, Suggestion::model()
			->whereProof($eProof)
			->whereSource(Suggestion::CASH)
			->whereStatus(Suggestion::PROPOSED)
			->getColumn('cash')
			->getIds());

		if($cash !== []) {

			$cCash = \cash\Cash::model()
				->select(['id', 'description', 'amountIncludingVat'])
				->whereId('IN', $cash)
				->getCollection();

			foreach($cCash as $eCash) {

				$labels[] = $eCash['description'];

				if(in_array($eCash['id'], $cashAttached)) {
					$amounts[] = abs($eCash['amountIncludingVat']);
				}

			}

		}

		return ['labels' => $labels, 'amounts' => $amounts];

	}

	/**
	 * Le nom lu resté douteux passe dans `thirdPartyName` quand un libellé arrivé depuis la lecture le
	 * confirme (`getWitnesses()`) : une opération proposée ou rattachée. Le tiers se reconnaît alors par
	 * ce nom, s'il ne l'était pas déjà par le SIREN. Le justificatif se relit sous verrou dans la
	 * transaction de l'appelant, une correction à la main du tiers l'emportant toujours.
	 */
	public static function confirmThirdPartyName(Proof $eProof): void {

		$eProof = Proof::model()
			->select(['id', 'fileName', 'nature', 'thirdPartyName', 'thirdPartyNameDoubtful', 'siren', 'vatNumber', 'thirdParty', 'edited', 'doubted'])
			->whereId($eProof)
			->getForUpdate();

		if(
			$eProof->empty() or
			$eProof['thirdPartyNameDoubtful'] === NULL or
			$eProof['edited']->value(Proof::THIRD_PARTY) or
			self::isNameConfirmedLater($eProof, self::getWitnesses($eProof)['labels']) === FALSE
		) {
			return;
		}

		$eProof['thirdPartyName'] = $eProof['thirdPartyNameDoubtful'];
		$eProof['thirdPartyNameDoubtful'] = NULL;
		$eProof['doubted']->value(Proof::THIRD_PARTY, FALSE);

		$properties = ['thirdPartyName', 'thirdPartyNameDoubtful', 'doubted'];

		if($eProof['thirdParty']->empty()) {
			$eProof['thirdParty'] = MatchLib::getThirdParty($eProof, \structure\Structure::getConnected());
			$properties[] = 'thirdParty';
		}

		ProofLib::update($eProof, $properties);

	}

	/**
	 * Le libellé arrivé depuis la lecture confirme-t-il le nom resté douteux ? Celui du virement d'un salaire
	 * écrit le salarié par son nom collé à l'initiale de son prénom (« MORELC »), où ses mots ne se lisent pas
	 * un à un : pour un bulletin de paie, cette forme confirme aussi le nom (`SuggestionLib::isPayeeInLabels()`).
	 * Faute de quoi le salarié d'un bulletin ne serait presque jamais confirmé, et le tiers ne compterait pas
	 * dans l'indice de confiance du virement qui le paie.
	 *
	 * @param array<?string> $labels
	 */
	private static function isNameConfirmedLater(Proof $eProof, array $labels): bool {

		if(\thirdParty\ThirdPartyLib::isNameConfirmed($eProof['thirdPartyNameDoubtful'], $labels)) {
			return TRUE;
		}

		return ($eProof['nature'] === Proof::PAYSLIP and SuggestionLib::isPayeeInLabels($eProof['thirdPartyNameDoubtful'], $labels));

	}

	/**
	 * Une structure redevable de la TVA autoliquide sur AE comme sur K.
	 *
	 * Une structure qui n'est pas redevable de la TVA reste un assujetti, et doit la TVA d'un service que
	 * lui rend un prestataire qui n'est pas établi en France, de l'Union européenne ou d'ailleurs (CGI,
	 * art. 259, 1° et 283, 2), sans seuil. Les autres cas de la mention AE, ceux d'un fournisseur établi en
	 * France, visent un preneur identifié à la TVA en France (CGI, art. 283, 1, deuxième alinéa, et 283,
	 * 2 quinquies, 2 sexies et 2 octies), ou, pour la sous-traitance du bâtiment (CGI, art. 283, 2 nonies),
	 * l'entreprise principale d'un chantier : la lecture ne la lui pose pas, et l'interrupteur de la fiche
	 * reste là pour la mettre (décidé le 2026-11-04). Sur K, une acquisition intracommunautaire de biens, elle
	 * n'autoliquide pas tant que ses acquisitions restent sous 10 000 € l'année civile en cours comme la
	 * précédente (CGI, art. 256 bis, I, 2°) : rien ne se pose d'office, et l'interrupteur sert à qui a
	 * dépassé le seuil ou opté (CGI, art. 260 CA).
	 *
	 * `$seller` est `NULL` pour une vente, qui porte la mention que la structure a facturée sans
	 * fournisseur à situer, et pour une pièce qui ne nomme pas son vendeur : la mention s'y pose comme pour
	 * un fournisseur que rien ne situe.
	 *
	 * L'assujettissement est celui de la date de la pièce, ou du jour de la lecture sans date lisible, et
	 * il est pris tel que la configuration le dit à la lecture : une structure qui n'a pas encore répondu
	 * compte comme non redevable (`ConfigurationLib::getHasVatByDate()`), et seule une relecture refait
	 * le calcul.
	 */
	private static function isAutoLiquidation(?string $category, ?string $date, ?array $seller, \structure\Structure $eStructure): bool {

		if($category === NULL) {
			return FALSE;
		}

		if(\structure\ConfigurationLib::getHasVatByDate($eStructure, $date ?? \Clock::date())) {
			return TRUE;
		}

		return match($category) {
			'AE' => ($seller === NULL or self::isEstablishedInFrance($seller) === FALSE),
			'K' => FALSE,
		};

	}

	/**
	 * Le fournisseur est établi en France quand la pièce lui donne un numéro de TVA français, ou, sans
	 * numéro de TVA, un SIREN : seule une entreprise française en a un. Le SIREN se reconnaît à sa clé, neuf
	 * chiffres seuls pouvant être le numéro d'un fournisseur étranger, comme un EIN américain. Une pièce qui
	 * ne lui donne ni l'un ni l'autre le dit établi ailleurs, une facture française portant le SIREN de son
	 * émetteur.
	 *
	 * Sans l'adresse du vendeur, deux pièces se rangent mal : celle d'un fournisseur établi ailleurs mais
	 * identifié en France, dont le numéro de TVA commence par FR, et une facture française dont le SIREN n'a
	 * pas été lu. L'interrupteur de la fiche corrige l'une et l'autre.
	 */
	private static function isEstablishedInFrance(array $seller): bool {

		$vatNumber = self::getVatNumber($seller['vatNumber']);

		if($vatNumber !== NULL) {
			return str_starts_with($vatNumber, 'FR');
		}

		$siren = self::getSiren($seller['siren']);

		return ($siren !== NULL and \taxReturn\TaxReturnLib::checkSirenKey($siren));

	}

	private static function isStructure(array $party, \structure\Structure $eStructure): bool {

		$siren = self::getSiren($party['siren']);
		$sirenStructure = self::getSiren($eStructure['siret']);

		if($siren !== NULL and $sirenStructure !== NULL) {
			return ($siren === $sirenStructure);
		}

		if($party['name'] === NULL) {
			return FALSE;
		}

		$name = self::getNameKey($party['name']);

		return (
			$name === self::getNameKey($eStructure['name']) or
			($eStructure['legalName'] !== NULL and $name === self::getNameKey($eStructure['legalName']))
		);

	}

	/**
	 * Le nom lu est l'un des noms de l'administration fiscale (`TAX_AUTHORITY_NAMES`), comparés sans accent,
	 * sans casse et sans les espaces de bord : une pièce imprime « DGFiP » comme « Direction Generale des
	 * Finances Publiques ». Tout ce qui s'y ajoute en fait un autre nom (décidé le 2026-11-14).
	 */
	private static function isTaxAuthority(?string $name): bool {

		if($name === NULL) {
			return FALSE;
		}

		$getKey = fn(string $value) => trim(iconv('UTF-8', 'ASCII//TRANSLIT', mb_strtolower($value)));

		return in_array($getKey($name), array_map($getKey, self::TAX_AUTHORITY_NAMES), TRUE);

	}

	private static function getNameKey(string $name): string {
		return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $name));
	}

	/**
	 * L'associé qu'un appel de cotisations désigne sans aucun doute : le cotisant lu porte le nom d'un seul
	 * des associés, tiers à qui un compte courant d'associé est ouvert, qui ont un et un seul sous-compte de
	 * cotisations sociales personnelles (`AccountLib::getSocialChargeClassesByThirdParty()`). Sinon aucun, et
	 * la saisie propose le compte habituel de l'organisme ou laisse le choix (`WritingLib::getAccountLabel()`).
	 */
	private static function getAssociateByBuyer(?array $buyer): \thirdParty\ThirdParty {

		if($buyer === NULL or $buyer['name'] === NULL) {
			return new \thirdParty\ThirdParty();
		}

		$name = self::getPersonKey($buyer['name']);

		if($name === NULL) {
			return new \thirdParty\ThirdParty();
		}

		$classesByThirdParty = array_filter(\account\AccountLib::getSocialChargeClassesByThirdParty(), fn(array $classes) => count($classes) === 1);
		$associates = \account\AccountLib::filterAssociateThirdParties(array_keys($classesByThirdParty));

		if($associates === []) {
			return new \thirdParty\ThirdParty();
		}

		$cThirdPartyNamed = \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->whereId('IN', $associates)
			->getCollection()
			->find(fn(\thirdParty\ThirdParty $eThirdParty) => self::getPersonKey($eThirdParty['name']) === $name);

		return ($cThirdPartyNamed->count() === 1) ? $cThirdPartyNamed->first() : new \thirdParty\ThirdParty();

	}

	/**
	 * Le nom d'une personne en mots triés, sans civilité ni majuscule : « M. DUPONT Jean » et « Jean Dupont »
	 * se valent. `NULL` sous deux mots, un nom seul pouvant désigner plusieurs personnes d'une famille.
	 */
	private static function getPersonKey(string $name): ?string {

		$words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), flags: PREG_SPLIT_NO_EMPTY);
		$words = array_values(array_diff($words, self::CIVILITIES));

		if(count($words) < 2) {
			return NULL;
		}

		sort($words);

		return implode(' ', $words);

	}

	/**
	 * Le mode du justificatif qui contient ce moyen de paiement (`ProofSetting::PAYMENT_METHOD_FQNS`), `NULL`
	 * pour un moyen qu'aucun mode ne contient ou pour un code de Factur-X sans équivalent sûr.
	 */
	public static function getPaymentMethodByFqn(?string $fqn): ?string {

		foreach(ProofSetting::PAYMENT_METHOD_FQNS as $paymentMethod => $fqns) {
			if(in_array($fqn, $fqns, TRUE)) {
				return $paymentMethod;
			}
		}

		return NULL;

	}

	/**
	 * Le SIREN d'un SIREN ou d'un SIRET imprimé : neuf chiffres, ou quatorze dont il est le préfixe,
	 * espaces et points écartés. Toute autre forme ne dit rien de sûr.
	 */
	public static function getSiren(?string $value): ?string {

		if($value === NULL) {
			return NULL;
		}

		$digits = preg_replace('/[\s.\-]+/u', '', $value);

		if(preg_match('/^([0-9]{9})([0-9]{5})?$/', $digits, $match) !== 1) {
			return NULL;
		}

		return $match[1];

	}

	/** Le SIRET imprimé, quatorze chiffres, espaces et points écartés ; neuf chiffres seuls n'en sont pas un. */
	public static function getSiret(?string $value): ?string {

		if($value === NULL) {
			return NULL;
		}

		$digits = preg_replace('/[\s.\-]+/u', '', $value);

		return (preg_match('/^[0-9]{14}$/', $digits) === 1) ? $digits : NULL;

	}

	public static function getVatNumber(?string $value): ?string {

		if($value === NULL) {
			return NULL;
		}

		$vatNumber = strtoupper(preg_replace('/[\s.\-]+/u', '', $value));

		// Deux lettres de pays puis au moins deux chiffres : « NON ASSUJETTI » imprimé à la place n'en est pas un
		if(preg_match('/^[A-Z]{2}(?=(?:[A-Z]*[0-9]){2})[A-Z0-9]{2,12}$/', $vatNumber) !== 1) {
			return NULL;
		}

		return $vatNumber;

	}

	/**
	 * Le SIREN d'un numéro de TVA français dont la clé est juste, `NULL` sinon. La clé est
	 * `(12 + 3 × (SIREN mod 97)) mod 97`, et le SIREN doit passer la sienne : un numéro mal lu ne désigne
	 * personne. Une clé alphanumérique, attribuée à défaut de SIREN, n'en porte aucun.
	 */
	public static function getSirenByVatNumber(?string $vatNumber): ?string {

		if($vatNumber === NULL or preg_match('/^FR([0-9]{2})([0-9]{9})$/', $vatNumber, $match) !== 1) {
			return NULL;
		}

		$siren = $match[2];

		if(
			\taxReturn\TaxReturnLib::checkSirenKey($siren) === FALSE or
			$vatNumber !== self::getVatNumberBySiren($siren)
		) {
			return NULL;
		}

		return $siren;

	}

	/** Le numéro de TVA français d'un SIREN, sous la forme que `getVatNumber()` rend. */
	public static function getVatNumberBySiren(string $siren): string {

		return \main\PlaceLib::getVatNumberBySiren($siren);

	}

	private static function getText(?string $value, string $property): ?string {

		if($value === NULL) {
			return NULL;
		}

		$value = trim($value);

		[, $max] = Proof::model()->getPropertyRange($property);

		if($value === '' or mb_strlen($value) > $max) {
			return NULL;
		}

		return $value;

	}

	private static function getDate(?string $date): ?string {

		if($date === NULL or preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $match) !== 1) {
			return NULL;
		}

		return checkdate((int)$match[2], (int)$match[3], (int)$match[1]) ? $date : NULL;

	}

	/**
	 * L'empreinte des pages, dans l'ordre : une page ajoutée, retirée, déplacée ou rendue la change.
	 */
	public static function getHash(\Collection $cFile): string {

		$hashes = [];

		foreach($cFile as $eFile) {
			$hashes[] = $eFile['position'].':'.$eFile['sha256'].':'.($eFile['hash'] === NULL ? '0' : '1');
		}

		return sha1(implode("\n", $hashes));

	}

}
?>
