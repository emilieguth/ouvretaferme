<?php
namespace external;

/**
 * La lecture d'un document de vente, en tâche de fond (R-05) : une feuille AmapJ et une facture Factur-X se
 * relèvent ici, tout autre document par la lecture de l'installation (`ReaderLib`), qui reconnaît le type du
 * document (ticket de balance, facture ou ticket de caisse, R-40, R-43) et relève l'en-tête, les deux
 * parties et les articles sans rien calculer (R-06, R-07). Tout ce qui se calcule se fait ici, en PHP :
 * le refus d'un document qui n'est pas une vente de la structure (R-41, R-41b, R-42, R-42b, CL-74), le
 * dédoublonnage des photos qui se chevauchent, l'écart des lignes à zéro, la TVA répartie par taux et
 * ramenée sur chaque ligne (R-45), la date de la vente (R-11, R-52). Le contrôle par le total ne se
 * fait pas à la lecture mais à l'affichage et à l'import (`DocumentLib::getControl()`), parce que les
 * lignes se corrigent entre les deux (R-33).
 *
 * ⚠️ Un document porte en tête le nom, l'adresse et le téléphone de la structure, une facture ceux de
 * son client : rien de ce que la lecture rend ne passe dans une exception, celle d'une tâche de la file
 * finissant dans `dev\Error`.
 */
class ReadLib {

	const TREAT = 'external.read';

	/**
	 * La durée laissée à la lecture d'un document de huit photos, sous les deux heures de
	 * `QueueLib::EXPIRE`.
	 */
	const DURATION = 30 * 60;

	/**
	 * Les clés du relevé d'un document, tel que la lecture de l'installation (`ReaderLib`), `ReadFacturxLib`
	 * et `ReadAmapjLib` le rendent et que `write()` le lit, puis celles de chacun de ses articles.
	 */
	const KEYS = [
		'type', 'conversation', 'depot_vente', 'releve_ventes', 'nature', 'balance', 'rapport', 'numero', 'logiciel', 'date_document', 'date_livraison', 'date_phrase', 'date_echeance',
		'base', 'total', 'tva', 'tva_par_taux', 'especes', 'hors_especes', 'tickets', 'tickets_vendeurs', 'commission', 'acquittee', 'cloture', 'emetteur', 'client', 'articles',
	];

	const ARTICLE_KEYS = ['numero', 'libelle', 'quantite', 'unite', 'pieces', 'poids', 'passages', 'montant', 'montant_ht', 'tva', 'taux', 'conditionnement', 'contenu', 'photo'];

	const OTHER_CATALOG = 500;

	const CONTENT_UNITS = ['kg', 'gram', 'liter', 'milliliter'];

	/**
	 * Les noms qu'une caisse donne à la variante unique d'un article, qui n'ajoutent rien à son nom :
	 * « Standard » et « Article de base » sur un rapport de ventes par article de Square. Comparés en
	 * minuscules (`getLabel()`).
	 */
	const VARIANTS_GENERIC = ['standard', 'article de base'];

	const DAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

	const TYPES = [
		'balance' => Document::BALANCE,
		'facture' => Document::INVOICE,
		'caisse' => Document::RECEIPT,
		'commande' => Document::ORDER,
	];

	/**
	 * Les natures qui refusent le document quel que soit son type (R-41, R-42b, CL-74).
	 */
	const REFUSALS = [
		'plusieurs' => Document::SEVERAL,
		'brouillon' => Document::DRAFT,
		'devis' => Document::QUOTE,
		'specimen' => Document::SPECIMEN,
		'avoir' => Document::CREDIT_NOTE,
		'acompte' => Document::DEPOSIT,
	];

	/**
	 * Le consommateur de la file. `$facturx(string $pdf): ?string` remplace dans les tests la lecture du XML
	 * du Factur-X d'un PDF (`\invoicing\FacturxLib::read()`) ; la lecture de l'installation se remplace par sa
	 * façade (`ReaderLib`).
	 */
	public static function treatByTask(\queue\Task $eTask, ?\Closure $facturx = NULL): void {

		// La file tourne hors de toute page : le document vit dans la base de la structure de la tâche,
		// qu'il faut connecter avant de le lire. Une même passe du runner change de base à chaque structure.
		$eStructure = \structure\StructureLib::getById($eTask['reference']);

		if($eStructure->empty()) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$eDocument = Document::model()
			->select(Document::getSelection())
			->whereId($eTask['element'])
			->get();

		if($eDocument->empty() or $eDocument['status'] !== Document::READING) {
			return;
		}

		$deadline = \Clock::timestamp() + self::DURATION;

		// La tâche poussée au dépôt n'a pas de charge : une absence vaut lecture ordinaire
		$single = (($eTask['payload']['single'] ?? FALSE) === TRUE);

		$facturx ??= fn(string $pdf) => \invoicing\FacturxLib::read($pdf);

		// Une lecture qui lève à chaque essai laisserait le document en lecture pour toujours, la file
		// ne prévenant pas son consommateur : au dernier essai, il passe à « lecture interrompue » (CL-33),
		// et l'exception remonte quand même pour que la file compte l'échec et le signale.
		try {

			$cFile = FileLib::getByDocument($eDocument, withContent: TRUE);

			$isPdf = $cFile->find(fn(File $eFile) => $eFile['type'] === File::PDF)->notEmpty();

			// Une feuille de distribution AmapJ est seule dans son dépôt (`DocumentLib::create()`), et se lit
			// sans aucune lecture de l'installation : elle rend un relevé, ou la cause de son refus
			$sheet = ($cFile->first()['type'] === File::XLS) ?
				ReadAmapjLib::read($cFile->first()['content']) :
				NULL;

			$refusal = is_string($sheet) ? $sheet : NULL;

			if(is_array($sheet)) {
				$reading = $sheet;
			} else if($isPdf) {
				$reading = ReadFacturxLib::read($cFile->first()['content'], \product\UnitLib::getByStructure($eStructure), $facturx);
			} else {
				$reading = NULL;
			}

			$deposited = substr($eDocument['createdAt'], 0, 10);

			if($reading === NULL and $sheet === NULL) {

				// La tâche sert aussi la feuille AmapJ et le Factur-X, qui se lisent sans lecture de l'installation,
				// d'où la garde ici et non au dépôt : sans lecture, le document passe en lecture interrompue
				// sans lever, pour que la file ne le rejoue pas jusqu'au dernier essai
				if(ReaderLib::exists() === FALSE) {
					self::fail($eDocument, $eStructure);
					return;
				}

				$reading = ReaderLib::read($eStructure, $cFile, $deposited, $single, self::getCatalogReader($eStructure), self::getGapReader($eStructure), $deadline);

			}

			// Une photo que la lecture ordinaire laisse illisible ou prend pour un spécimen se relit entière, une
			// fois, en dernier recours (décidé le 2026-11-25, sur le modèle des justificatifs) : le texte lu d'une
			// impression mal reconnue peut être faux sans que rien d'autre le rattrape. Un PDF et une feuille
			// AmapJ ne se relisent pas : ni l'un ni l'autre n'est une photo.
			$rereadable = $cFile->first()->isPhoto();

			$typed = self::writeLocked($eDocument, $eStructure, $reading, $refusal, is_array($sheet) ? $sheet : NULL, $isPdf, $rereadable);

			if($typed === NULL) {

				// Rien d'écrit sans relecture possible, ou sur un document qui n'est plus à lire, est un abandon
				// pendant la lecture (R-34) : il ne repart pas en relecture
				if(
					$rereadable === FALSE or
					Document::model()->select(['status'])->whereId($eDocument['id'])->get()['status'] !== Document::READING
				) {
					return;
				}

				$readingWhole = ReaderLib::readWhole($eStructure, $cFile, $deposited, $single, self::getCatalogReader($eStructure), self::getGapReader($eStructure), $deadline);

				$typed = ($readingWhole === NULL) ?
					NULL :
					self::writeLocked($eDocument, $eStructure, $readingWhole, NULL, NULL, $isPdf, TRUE);

				// Une relecture qui ne vaut pas mieux laisse l'issue de la première lecture
				$typed ??= self::writeLocked($eDocument, $eStructure, $reading, NULL, NULL, $isPdf, FALSE);

				if($typed === NULL) {
					return;
				}

			}

			\selling\ExternalRegisterLib::synchronizeDocument($eStructure, $eDocument['id'], read: TRUE, typed: $typed);

		} catch(\queue\TaskPostponed $exception) {
			// Un report n'est pas un échec : la file ne compte pas l'essai
			throw $exception;
		} catch(\Throwable $exception) {

			if($eTask['tries'] + 1 >= \queue\QueueLib::TRIES) {
				self::fail($eDocument, $eStructure);
			}

			throw $exception;

		}

	}

	/**
	 * Le catalogue que reçoit la lecture (`ReaderLib`), lu seulement quand la lecture le demande : les
	 * correspondances retenues par la structure, les plus récentes d'abord, et ses produits (`getCatalog()`).
	 *
	 * @return \Closure(): array{\Collection, \Collection}
	 */
	private static function getCatalogReader(\structure\Structure $eStructure): \Closure {

		return function() use($eStructure): array {

			$cMapping = Mapping::model()
				->select(['label', 'product'])
				->sort(['updatedAt' => SORT_DESC])
				->getCollection(0, self::OTHER_CATALOG);

			return [self::getCatalog($eStructure, $cMapping), $cMapping];

		};

	}

	/**
	 * L'écart d'un relevé à son total imprimé (`getGap()`), pour `ReaderLib`. Les unités de la structure se
	 * lisent au premier appel, une fois pour les deux écarts que compare une correction.
	 *
	 * @return \Closure(array): ?float
	 */
	private static function getGapReader(\structure\Structure $eStructure): \Closure {

		$cUnit = NULL;

		return function(array $reading) use($eStructure, &$cUnit): ?float {

			$cUnit ??= \product\UnitLib::getByStructure($eStructure);

			return self::getGap($reading, $cUnit);

		};

	}

	/**
	 * Écrit la lecture sous verrou, et rend si elle a donné un type au document (`write()`), ou `NULL` quand
	 * rien ne s'est écrit : le document abandonné pendant la lecture, ou, sous `$rereadable`, une issue
	 * illisible ou un refus pour spécimen, que la relecture peut changer. L'écriture porte sur une copie du
	 * document, pour que celle qui n'a rien écrit ne laisse aucune valeur lue à la suivante. `$sheet` est la
	 * feuille AmapJ lue, dont les adhérents s'écrivent avec elle.
	 */
	private static function writeLocked(Document $eDocument, \structure\Structure $eStructure, ?array $reading, ?string $refusal, ?array $sheet, bool $isPdf, bool $rereadable): ?bool {

		$eDocumentWritten = clone $eDocument;

		// Ouverte après la lecture, qui dure des minutes : la transaction ne couvre
		// que l'écriture du document et de ses lignes, qui n'existent pas l'un sans l'autre.
		Document::model()->beginTransaction();

		try {

			// Le document a pu être abandonné pendant la lecture (R-34) : il ne s'écrit que s'il est encore à
			// lire, relu sous verrou pour qu'un abandon ne passe pas entre la relecture et l'écriture
			$eDocumentLocked = Document::model()
				->select(['status'])
				->whereId($eDocumentWritten['id'])
				->getForUpdate();

			if($eDocumentLocked['status'] !== Document::READING) {

				Document::model()->commit();
				return NULL;

			}

			$typed = ($refusal !== NULL) ?
				self::writeRefusal($eDocumentWritten, $refusal) :
				self::write($eDocumentWritten, $eStructure, $reading, $isPdf, $rereadable);

			if($sheet !== NULL and $eDocumentWritten['status'] === Document::READ) {
				self::writeMembers($eDocumentWritten, $eStructure, $sheet);
				SheetLib::writeModeCustomer($eDocumentWritten);
			}

		} catch(\Throwable $exception) {
			Document::model()->rollBack();
			throw $exception;
		}

		Document::model()->commit();

		return $typed;

	}

	/**
	 * Rattrape, une fois par jour, les documents restés en lecture que la file ne lira plus : leur
	 * tâche a échoué hors du consommateur (lanceur tué, `QueueLib::release()`), ou elle a disparu,
	 * purgée par `TaskLib::cleanFailed()` avant que ce rattrapage existe. Ils passent en lecture
	 * interrompue, comme au dernier essai (CL-33), sans repartir en lecture : le redépôt est à
	 * l'utilisateur.
	 *
	 * Les bases se relèvent par `DocumentLib::getBases()` et se comptent en SQL brut : `connectDatabase()`
	 * migre la base qu'il ouvre, il n'est donc appelé que sur celles qui portent un document en lecture.
	 */
	public static function rescue(): void {

		$database = \structure\Structure::model()->pdo();

		foreach(DocumentLib::getBases() as $structureId => $base) {

			$reading = (int)$database->select('
				SELECT COUNT(*) FROM '.$database->api->field($base).'.'.$database->api->field(Document::model()->getTable()).'
				WHERE status = '.$database->api->quote(Document::READING).'
			')->fetchColumn();

			if($reading === 0) {
				continue;
			}

			$eStructure = \structure\StructureLib::getById($structureId);

			if($eStructure->empty()) {
				continue;
			}

			\structure\StructureLib::connectDatabase($eStructure);

			self::rescueStructure($eStructure);

		}

	}

	/**
	 * Une tâche en attente ou en cours lira son document. Un document lu entre la relecture de la
	 * liste et sa tâche supprimée n'est plus en lecture : `fail()` le relit sous verrou.
	 */
	public static function rescueStructure(\structure\Structure $eStructure): void {

		$cDocument = Document::model()
			->select(['id', 'status'])
			->whereStatus(Document::READING)
			->getCollection(index: 'id');

		if($cDocument->empty()) {
			return;
		}

		$cTask = \queue\TaskLib::getByElements($eStructure['id'], self::TREAT, $cDocument->getIds());

		foreach($cDocument as $eDocument) {

			if(
				$cTask->offsetExists($eDocument['id']) and
				$cTask[$eDocument['id']]['status'] !== \queue\Task::FAILED
			) {
				continue;
			}

			self::fail($eDocument, $eStructure);

		}

	}

	// Relu sous verrou comme l'écriture : un document abandonné ou redéposé pendant la lecture garde son état
	private static function fail(Document $eDocument, \structure\Structure $eStructure): void {

		Document::model()->beginTransaction();

		try {

			$eDocumentLocked = Document::model()
				->select(['id', 'status'])
				->whereId($eDocument['id'])
				->getForUpdate();

			if($eDocumentLocked['status'] === Document::READING) {
				$eDocumentLocked['status'] = Document::FAILED;
				DocumentLib::update($eDocumentLocked, ['status']);
			}

		} catch(\Throwable $exception) {
			Document::model()->rollBack();
			throw $exception;
		}

		Document::model()->commit();

		\selling\ExternalRegisterLib::synchronizeDocument($eStructure, $eDocument['id']);

	}

	/**
	 * Écrit ce que la lecture a rendu : le document illisible, refusé, ou lu avec ses lignes. Un document
	 * refusé garde son type, son numéro et ses deux parties, que le message de refus nomme, mais aucune
	 * ligne : il ne s'importera pas. Rend si la lecture a donné un type au document, ce que le registre
	 * garde d'un refus (R-3). Sous `$rereadable`, une issue illisible ou un refus pour spécimen n'écrit rien
	 * et rend `NULL` : la photo se relit entière (`treatByTask()`).
	 */
	private static function write(Document $eDocument, \structure\Structure $eStructure, ?array $reading, bool $isPdf, bool $rereadable = FALSE): ?bool {

		if($reading !== NULL and $reading['conversation'] and $reading['articles'] === []) {
			$reading = array_merge($reading, ['type' => NULL, 'nature' => 'vente']);
		}

		if(self::isOther($reading)) {
			return self::writeOther($eDocument, $eStructure, $reading, $isPdf, $rereadable);
		}

		$type = ($reading === NULL) ? NULL : (self::TYPES[$reading['type'] ?? ''] ?? NULL);

		// Un devis n'est aucun des quatre documents, et la lecture le rend sans
		// type : sa nature le refuse quand même, pour que l'écran dise pourquoi plutôt que « illisible »
		if($type === NULL and $reading !== NULL and array_key_exists($reading['nature'], self::REFUSALS)) {

			if($rereadable and self::REFUSALS[$reading['nature']] === Document::SPECIMEN) {
				return NULL;
			}

			$eDocument->merge([
				'status' => Document::REFUSED,
				'refusal' => self::REFUSALS[$reading['nature']],
			]);

			DocumentLib::update($eDocument, ['status', 'refusal']);

			return FALSE;

		}

		if($type === NULL) {
			return self::writeUnreadable($eDocument, FALSE, $rereadable);
		}

		$cUnit = \product\UnitLib::getByStructure($eStructure);

		$eDocument->merge([
			'type' => $type,
			// Un ticket de caisse garde sa balance et son rapport : le rapport Z de sa période en retire la vente
			'scale' => ($type === Document::INVOICE) ? NULL : self::getNumber($reading['balance'], 30),
			'report' => ($type === Document::INVOICE) ? NULL : self::getNumber($reading['rapport'], 30),
			'number' => ($type === Document::BALANCE) ? NULL : self::getNumber($reading['numero'], 50),
			'software' => self::getNumber($reading['logiciel'], 50),
			'documentDate' => self::getDocumentDate($reading['date_document']),
			'dueDate' => self::getDocumentDate($reading['date_echeance']),
			'taxes' => self::getTaxes($reading),
			'amountIncludingVat' => self::getAmount($reading['total']),
			'vat' => self::getAmount($reading['tva']),
			'vatRates' => self::getVatRates($reading['tva_par_taux']),
			'seller' => self::getParty($reading['emetteur']),
			'buyer' => self::getParty($reading['client']),
			'paid' => ($type === Document::INVOICE) ? $reading['acquittee'] : NULL,
			'cash' => self::getAmount($reading['especes']),
			'nonCash' => self::getAmount($reading['hors_especes']),
			'tickets' => ($type === Document::BALANCE) ? self::getTickets($reading['tickets'], $reading['tickets_vendeurs']) : NULL,
		]);

		$vatRatesRepaired = self::getVatRatesRead($reading);

		if($vatRatesRepaired !== $eDocument['vatRates']) {
			$eDocument['vatRates'] = $vatRatesRepaired;
			$eDocument['vat'] = $vatRatesRepaired[0]['vat'];
		}

		// R-52 : la date de livraison, sinon celle du document, sinon celle que porte le numéro de rapport
		$eDocument['date'] = self::getPastDate(self::getDocumentDate($reading['date_livraison'])) ??
			self::getPastDate($eDocument['documentDate']) ??
			self::getDate($eDocument['report']);

		$properties = ['type', 'scale', 'report', 'number', 'software', 'documentDate', 'dueDate', 'taxes', 'amountIncludingVat', 'vat', 'vatRates', 'seller', 'buyer', 'paid', 'cash', 'nonCash', 'tickets', 'date'];

		$refusal = self::getRefusal($eDocument, $eStructure, $reading['nature'], $reading['cloture'], $isPdf, self::isConsignment($reading));

		if($refusal !== NULL) {

			if($rereadable and $refusal === Document::SPECIMEN) {
				return NULL;
			}

			$eDocument->merge([
				'status' => Document::REFUSED,
				'refusal' => $refusal,
			]);

			DocumentLib::update($eDocument, array_merge(['status', 'refusal'], $properties));

			return TRUE;

		}

		if($type === Document::ORDER) {
			return self::writeOrder($eDocument, $eStructure, $reading, $cUnit, $properties, $rereadable);
		}

		$cLine = self::getLinesRead($reading, $cUnit);

		// Un ticket se complète en « Divers » jusqu'à son total, une facture seulement quand elle n'imprime
		// aucun article : ses lignes sont celles d'une pièce, et un écart s'y corrige plutôt qu'il ne se comble
		$cLineRemainder = ($type !== Document::INVOICE or $cLine->empty()) ?
			self::getLinesRemainder($eStructure, $eDocument, $cLine) :
			new \Collection();

		if($cLine->empty() and $cLineRemainder->empty() and $eDocument['amountIncludingVat'] === NULL) {
			return self::writeUnreadable($eDocument, TRUE, $rereadable);
		}

		// Une TVA totale que le document n'imprime pas se lit dans sa ventilation par taux, qui en est le détail
		if($eDocument['vat'] === NULL and $eDocument['vatRates'] !== NULL) {
			$eDocument['vat'] = round(array_sum(array_column($eDocument['vatRates'], 'vat')), 2);
		}

		$eDocument['status'] = Document::READ;
		$eDocument['sellerConfirmed'] = self::getSellerConfirmed($eDocument, $eStructure);
		$eDocument['vatPrinted'] = self::isVatPrinted($eDocument, $cLine, $cLineRemainder);

		DocumentLib::update($eDocument, array_merge(['status', 'sellerConfirmed', 'vatPrinted'], $properties));

		// Les « Divers » ne passent pas par la mémoire des associations, qui pourrait leur rendre un produit
		// alors qu'ils se disent sans produit
		$cLine->setColumn('document', $eDocument);
		MappingLib::apply($cLine);

		LineLib::createCollection($eDocument, $cLine->mergeCollection($cLineRemainder));

		return TRUE;

	}

	/**
	 * La vente de chaque adhérent d'une feuille AmapJ lue, en document enfant de la feuille (`sheet`) : une
	 * commande lue comme la feuille, aux seuls articles de l'adhérent et à son nom. Le prénom et le nom
	 * restent séparés dans `buyer`, pour le client que l'import créera. Aucun enfant n'entre dans la liste
	 * des ventes à importer ni au registre : la feuille les porte.
	 */
	private static function writeMembers(Document $eDocument, \structure\Structure $eStructure, array $reading): void {

		foreach($reading['adherents'] as $member) {

			$eMember = new Document([
				'sheet' => $eDocument,
			]);

			DocumentLib::createMember($eMember);

			$readingMember = array_merge($reading, [
				'total' => $member['total'],
				'client' => array_merge($reading['client'], ['nom' => $member['nom']]),
				'articles' => $member['articles'],
			]);

			unset($readingMember['adherents']);

			self::write($eMember, $eStructure, $readingMember, FALSE);

			if($eMember['status'] !== Document::READ) {
				throw new \Exception('Member of sheet #'.$eDocument['id'].' read as '.$eMember['status']);
			}

			$eMember['buyer'] += [
				'firstName' => ($member['prenom'] === '') ? NULL : $member['prenom'],
				'lastName' => ($member['nom_famille'] === '') ? NULL : $member['nom_famille'],
			];

			DocumentLib::update($eMember, ['buyer']);

		}

	}

	/**
	 * Un fichier refusé avant toute lecture, une feuille AmapJ que `ReadAmapjLib` ne lit pas : il n'a ni
	 * type ni lignes, et le registre n'en garde que le refus.
	 */
	private static function writeRefusal(Document $eDocument, string $refusal): bool {

		$eDocument->merge([
			'status' => Document::REFUSED,
			'refusal' => $refusal,
		]);

		DocumentLib::update($eDocument, ['status', 'refusal']);

		return FALSE;

	}

	/**
	 * Le document illisible, qui garde ce que sa lecture lui a donné de type (`$typed`, voir `write()`), ou
	 * rien sous `$rereadable` : la photo se relit entière avant que l'issue s'écrive (`treatByTask()`).
	 */
	private static function writeUnreadable(Document $eDocument, bool $typed, bool $rereadable): ?bool {

		if($rereadable) {
			return NULL;
		}

		$eDocument['status'] = Document::UNREADABLE;
		DocumentLib::update($eDocument, ['status']);

		return $typed;

	}

	private static function writeOrder(Document $eDocument, \structure\Structure $eStructure, array $reading, \Collection $cUnit, array $properties, bool $rereadable): ?bool {

		$cLine = ($reading['conversation'] and $reading['depot_vente'] === FALSE) ?
			self::getLinesOrder($reading['articles'], TRUE, $cUnit) :
			self::getLinesOrder($reading['articles'], FALSE, $cUnit, self::getTaxes($reading), self::getVatRatesRead($reading) ?? [], self::getRatesStructure($eStructure), $reading['depot_vente'] === FALSE);

		if($cLine->empty()) {
			return self::writeUnreadable($eDocument, TRUE, $rereadable);
		}

		$eDocument->merge([
			'taxes' => Document::INCLUDING,
			'amountIncludingVat' => NULL,
			'vat' => NULL,
			'vatRates' => NULL,
			'paid' => NULL,
			'cash' => NULL,
			'nonCash' => NULL,
			'commission' => $reading['depot_vente'] ? self::getCommission($reading['commission']) : NULL,
			'pricing' => self::getPricing($reading, $cLine),
			'date' => $reading['conversation'] ?
				(self::getDateConversation(self::getDocumentDate($reading['date_livraison']), $reading['date_phrase']) ?? substr($eDocument['createdAt'], 0, 10)) :
				(self::getDocumentDate($reading['date_livraison']) ?? $eDocument['documentDate']),
			'dateDeduced' => $reading['conversation'],
			'datePhrase' => $reading['conversation'] ? self::getText($reading['date_phrase'], 100) : NULL,
			'status' => Document::READ,
			'sellerConfirmed' => NULL,
			'vatPrinted' => FALSE,
		]);

		DocumentLib::update($eDocument, array_merge(['status', 'sellerConfirmed', 'vatPrinted', 'dateDeduced', 'datePhrase', 'commission', 'pricing'], $properties));

		$cLine->setColumn('document', $eDocument);
		MappingLib::apply($cLine);

		LineLib::createCollection($eDocument, $cLine);

		return TRUE;

	}

	/**
	 * Un état de dépôt-vente, dont l'émetteur et le client ne font pas un achat (`getRefusal()`) : un relevé
	 * dit dépôt-vente, qui imprime la commission retenue et des ventes qui la dépassent. Une facture de frais
	 * d'un magasin ou d'une plateforme, qui ne relève que sa commission, reste un achat (décidé le 2026-12-09).
	 * Les ventes se comptent aux montants imprimés, dans la base du document : une ligne d'un état hors taxes
	 * sans taux n'a pas de TTC, et son montant hors taxes suffit à la distinguer des frais.
	 */
	private static function isConsignment(array $reading): bool {

		$commission = self::getCommission($reading['commission']);

		return (
			$reading['depot_vente'] and
			$commission !== NULL and
			round(array_sum(array_map(fn(array $article) => (float)$article['montant'], $reading['articles'])), 2) > $commission
		);

	}

	/**
	 * La base de prix offerte au choix d'une commande ordinaire qui imprime un montant sur au moins une
	 * ligne : les montants pour un relevé de ventes déjà faites, le prix du client pour un bon de commande
	 * à livrer, que l'utilisateur peut inverser jusqu'à l'import. Un état de dépôt-vente n'a que ses
	 * montants (décidé le 2026-10-26), une conversation n'en imprime pas.
	 */
	private static function getPricing(array $reading, \Collection $cLine): ?string {

		if(
			$reading['depot_vente'] or
			$reading['conversation'] or
			$cLine->contains(fn(Line $eLine) => $eLine->hasAmountRead()) === FALSE
		) {
			return NULL;
		}

		return $reading['releve_ventes'] ? Document::DOCUMENT : Document::CATALOG;

	}

	private static function writeOther(Document $eDocument, \structure\Structure $eStructure, array $reading, bool $isPdf, bool $rereadable): ?bool {

		$other = $reading['autre'];

		if($other === NULL or $other['lignes'] === []) {
			return self::writeUnreadable($eDocument, FALSE, $rereadable);
		}

		$hasVat = $eStructure->hasVat();

		$taxes = ($hasVat and $other['base'] === 'ht') ? Document::EXCLUDING : Document::INCLUDING;

		$eDocument->merge([
			'type' => Document::OTHER,
			'scale' => NULL,
			'report' => NULL,
			'number' => self::getNumber($reading['numero'], 50),
			'software' => self::getNumber($reading['logiciel'], 50),
			'documentDate' => self::getDocumentDate($other['date_document']),
			'dueDate' => NULL,
			'taxes' => $taxes,
			'amountIncludingVat' => self::getAmount($other['total']),
			'vat' => self::getAmount($other['tva']),
			'vatRates' => NULL,
			'seller' => self::getParty($reading['emetteur']),
			'buyer' => self::getParty($reading['client']),
			'paid' => NULL,
			'cash' => NULL,
			'nonCash' => NULL,
			'tickets' => NULL,
			'commission' => NULL,
			'remarks' => ($other['remarques'] === []) ? NULL : $other['remarques'],
		]);

		$eDocument['date'] = self::getDocumentDate($reading['date_livraison']) ?? $eDocument['documentDate'];

		$properties = ['type', 'scale', 'report', 'number', 'software', 'documentDate', 'dueDate', 'taxes', 'amountIncludingVat', 'vat', 'vatRates', 'seller', 'buyer', 'paid', 'cash', 'nonCash', 'tickets', 'commission', 'remarks', 'date'];

		$refusal = self::getRefusal($eDocument, $eStructure, $reading['nature'], NULL, $isPdf, consignment: FALSE);

		if($refusal !== NULL) {

			$eDocument->merge([
				'status' => Document::REFUSED,
				'refusal' => $refusal,
			]);

			DocumentLib::update($eDocument, array_merge(['status', 'refusal'], $properties));

			return TRUE;

		}

		$cLine = new \Collection();
		$amounts = [];
		$products = [];

		[, $quantityMax] = Line::model()->getPropertyRange('quantity');

		foreach($other['lignes'] as $line) {

			$quantity = ($line['quantite'] === NULL) ? NULL : round(abs((float)$line['quantite']), 3);

			if($quantity === 0.0 or $quantity > $quantityMax) {
				continue;
			}

			$eProduct = $line['produit'];

			$position = $cLine->count();

			$cLine[] = new Line([
				'position' => $position,
				'number' => NULL,
				'label' => mb_substr($line['libelle'], 0, 255),
				'quantity' => $quantity,
				'unit' => new \product\Unit(),
				'packaging' => NULL,
				'unitPrinted' => NULL,
				'amountIncludingVat' => NULL,
				'vatAmount' => NULL,
				'vatRate' => ($line['taux'] === NULL) ? NULL : round((float)$line['taux'], 2),
				'vatDeduced' => ($line['taux'] === NULL),
				'quantityPassages' => FALSE,
				'product' => new \product\Product(),
				'productSuggested' => new \product\Product(),
				'free' => FALSE,
			]);

			$products[$position] = $eProduct;

			if($line['montant'] !== NULL) {
				$amounts[$position] = round((float)$line['montant'], 2);
			} else if($line['prix_unitaire'] !== NULL and $quantity !== NULL) {
				$amounts[$position] = round((float)$line['prix_unitaire'] * $quantity, 2);
			} else {
				$amounts[$position] = NULL;
			}

		}

		if($cLine->empty()) {
			return self::writeUnreadable($eDocument, FALSE, $rereadable);
		}

		$cLine->setColumn('document', $eDocument);
		MappingLib::apply($cLine);

		foreach($cLine as $eLine) {

			if($eLine['free']) {
				$eProduct = new \product\Product();
			} else if($eLine['product']->notEmpty()) {
				$eProduct = $eLine['product'];
			} else {
				$eProduct = $products[$eLine['position']];
				$eLine['productSuggested'] = $eProduct;
			}

			$eLine['unit'] = $eProduct->empty() ? new \product\Unit() : $eProduct['unit'];

			$amount = $amounts[$eLine['position']];

			$rate = ($amount === NULL or $hasVat === FALSE) ? NULL : DocumentLib::getRate($eStructure, $eLine, $eProduct);

			$eLine->merge([
				'vatRate' => $rate,
				'vatDeduced' => ($amount !== NULL and ($rate === NULL or $eLine['vatDeduced'])),
			]);

			if($amount === NULL or $amount === 0.0) {
				continue;
			}

			if($rate === NULL) {

				if($taxes === Document::EXCLUDING) {
					continue;
				}

				[$amountIncludingVat, $vat] = [$amount, NULL];

			} else {

				$vat = self::getVatFromRate($amount, $rate, $taxes);
				$amountIncludingVat = ($taxes === Document::EXCLUDING) ? round($amount + $vat, 2) : $amount;

			}

			if(self::acceptAmounts($amountIncludingVat, $vat, $rate) === FALSE) {
				continue;
			}

			$eLine->merge([
				'amountIncludingVat' => $amountIncludingVat,
				'vatAmount' => $vat,
			]);

		}

		$eDocument['status'] = Document::READ;
		$eDocument['sellerConfirmed'] = self::getSellerConfirmed($eDocument, $eStructure);
		$eDocument['vatPrinted'] = FALSE;

		DocumentLib::update($eDocument, array_merge(['status', 'sellerConfirmed', 'vatPrinted'], $properties));

		LineLib::createCollection($eDocument, $cLine);

		return TRUE;

	}

	/**
	 * Les lignes d'une commande. Tout document hors conversation passe `$taxes` : ses lignes gardent alors le
	 * montant imprimé, qui fait le prix de la vente d'un état de dépôt-vente, et celui d'une commande ordinaire
	 * selon sa base de prix (`Document.pricing`). Sur une commande ordinaire, `$excludingVatPrinted`, une ligne
	 * imprimée hors taxes sans taux garde son montant HT, dont le TTC suivra le taux du produit associé.
	 * Le taux d'une ligne qui imprime son montant hors taxes à côté du TTC se tire des deux (`getRateDeduced()`), parmi `$rates`, ceux de la structure : la colonne
	 * TVA d'un tel état peut imprimer un code (« 3 »), qu'aucun taux de la grille ne reconnaît. La
	 * ventilation imprimée ne se répartit sur les lignes que si elle les couvre
	 * (`isVatRatesCoveringLines()`) : un magasin y imprime celle de ses frais, facture du 05/11/2026.
	 *
	 * @param float[] $rates
	 */
	public static function getLinesOrder(array $articles, bool $conversation, \Collection $cUnit, ?string $taxes = NULL, array $vatRates = [], array $rates = [], bool $excludingVatPrinted = FALSE): \Collection {

		[, $quantityMax] = Line::model()->getPropertyRange('quantity');
		[, $packagingMax] = Line::model()->getPropertyRange('packaging');

		$cLine = new \Collection();
		$amounts = [];

		foreach($articles as $article) {

			$weight = self::getQuantityWeighed($article);

			if($weight !== NULL) {
				$quantity = abs($weight);
			} else {
				$quantity = ($article['quantite'] === NULL) ? NULL : round(abs((float)$article['quantite']), 3);
			}

			if($quantity === 0.0 or $quantity > $quantityMax) {
				continue;
			}

			$label = self::getLabel($article['libelle']);
			$unit = ($weight !== NULL) ? 'kg' : $article['unite'];

			$eUnitWeighed = $conversation ? self::getUnit($unit, $cUnit) : new \product\Unit();
			$weighed = (
				$weight !== NULL or
				($eUnitWeighed->notEmpty() and in_array($eUnitWeighed['fqn'], self::CONTENT_UNITS, TRUE))
			);

			[$eUnit, $packaging] = ($article['contenu'] === NULL or $weighed) ?
				[new \product\Unit(), NULL] :
				self::getContent((float)$article['contenu']['quantite'], $article['contenu']['unite'], $cUnit);

			if($packaging !== NULL and ($packaging <= 0.0 or $packaging > $packagingMax)) {
				[$eUnit, $packaging] = [new \product\Unit(), NULL];
			}

			// Une ligne pesée a sa quantité en kg, quel que soit le conditionnement imprimé à côté
			$printed = ($weight !== NULL) ? $unit : ($article['conditionnement'] ?? $unit);

			if($packaging === NULL) {
				$eUnit = self::getUnit($conversation ? $unit : $printed, $cUnit);
			}

			if($conversation) {

				if($quantity === NULL) {
					$printed = $article['conditionnement'];
				} else {
					$printed = $eUnit->empty() ? $unit : NULL;
				}

			}

			$cLine[] = new Line([
				'position' => $cLine->count(),
				'number' => self::getArticleNumber($article['numero']),
				'label' => mb_substr(($label === '') ? new LineUi()->getLabelEmpty() : $label, 0, 255),
				'quantity' => $quantity,
				'unit' => $eUnit,
				'packaging' => $packaging,
				'unitPrinted' => self::getUnitPrinted($printed),
				'amountIncludingVat' => NULL,
				'amountExcludingVatPrinted' => NULL,
				'vatAmount' => NULL,
				'vatRate' => NULL,
				'vatDeduced' => FALSE,
				'quantityPassages' => FALSE,
				'product' => new \product\Product(),
				'free' => FALSE,
			]);

			if($taxes !== NULL and $article['montant'] !== NULL) {
				$amounts[$cLine->count() - 1] = self::getAmountOrder($article, $taxes, $rates);
			}

		}

		if($amounts !== []) {

			if(self::isVatRatesCoveringLines($vatRates, $amounts, $taxes) === FALSE) {
				$vatRates = [];
			}

			self::fillAmountsOrder($cLine, self::fillVat($amounts, $taxes, $vatRates), $taxes, $excludingVatPrinted);

		}

		return $cLine;

	}

	/**
	 * Le montant, la TVA et le taux d'une ligne d'un état de dépôt-vente. Un taux lu hors de la grille de
	 * la structure n'en est pas un, et celui que donnent les deux montants imprimés l'emporte sur lui.
	 *
	 * @param float[] $rates
	 * @return array{amount: float, vat: ?float, rate: ?float}
	 */
	private static function getAmountOrder(array $article, string $taxes, array $rates): array {

		$amount = round((float)$article['montant'], 2);
		$amountExcludingVat = ($taxes === Document::INCLUDING and $article['montant_ht'] !== NULL) ? round((float)$article['montant_ht'], 2) : NULL;

		$rateDeduced = ($amountExcludingVat === NULL) ? NULL : self::getRateDeduced($amount, $amountExcludingVat, $rates);

		if($rateDeduced !== NULL) {
			return [
				'amount' => $amount,
				'vat' => round($amount - $amountExcludingVat, 2),
				'rate' => $rateDeduced,
			];
		}

		$rate = ($article['taux'] === NULL) ? NULL : round((float)$article['taux'], 2);

		return [
			'amount' => $amount,
			'vat' => ($article['tva'] === NULL) ? NULL : round((float)$article['tva'], 2),
			'rate' => in_array($rate, $rates, TRUE) ? $rate : NULL,
		];

	}

	/**
	 * Le seul taux de `$rates` qui porte le hors taxes imprimé sur le TTC imprimé, à l'écart près que
	 * laissent leurs deux arrondis (`ExternalSetting::VAT_AMOUNT_TOLERANCE`), sous la moitié de l'écart de
	 * deux taux voisins de la grille. NULL quand aucun taux ne tombe juste, ou que deux tombent juste.
	 *
	 * @param float[] $rates
	 */
	private static function getRateDeduced(float $amountIncludingVat, float $amountExcludingVat, array $rates): ?float {

		if(($amountIncludingVat < 0.0) !== ($amountExcludingVat < 0.0)) {
			return NULL;
		}

		$including = abs($amountIncludingVat);
		$excluding = abs($amountExcludingVat);

		// En centimes entiers, pour que l'écart d'un centime ne se perde pas dans l'arrondi des flottants
		$includingCents = (int)round($including * 100);
		$excludingCents = (int)round($excluding * 100);

		$gap = max(1, (int)floor(min(
			$includingCents * ExternalSetting::VAT_AMOUNT_TOLERANCE,
			$excludingCents * self::getRatesDistance($rates) / 100 / 2
		)));

		$candidates = array_values(array_filter($rates, fn(float $rate) => (
			abs((int)round($excluding * (1 + $rate / 100) * 100) - $includingCents) <= $gap
		)));

		return (count($candidates) === 1) ? $candidates[0] : NULL;

	}

	/**
	 * Le plus petit écart, en points, entre deux taux de la grille.
	 *
	 * @param float[] $rates
	 */
	private static function getRatesDistance(array $rates): float {

		sort($rates);

		$distance = 100.0;

		for($index = 1; $index < count($rates); $index++) {
			$distance = min($distance, $rates[$index] - $rates[$index - 1]);
		}

		return $distance;

	}

	/**
	 * Une ventilation couvre les lignes quand le montant qu'elle imprime, dans la base du document, retombe
	 * sur leur total, à un centime près par ligne pour l'arrondi de chacune. Une ventilation sans base ne se
	 * vérifie pas, et reste appliquée.
	 *
	 * @param array[] $vatRates
	 * @param array[] $amounts
	 */
	private static function isVatRatesCoveringLines(array $vatRates, array $amounts, string $taxes): bool {

		if($vatRates === [] or in_array(NULL, array_column($vatRates, 'base'), TRUE)) {
			return TRUE;
		}

		$amountPrinted = 0.0;

		foreach($vatRates as $vatRate) {
			$amountPrinted += ($taxes === Document::EXCLUDING) ? $vatRate['base'] : $vatRate['base'] + $vatRate['vat'];
		}

		$amountLines = array_sum(array_column($amounts, 'amount'));

		return (abs(round($amountPrinted - $amountLines, 2)) <= count($amounts) * 0.01);

	}

	/**
	 * Les taux de la grille de la structure, sans la place du taux inconnu.
	 *
	 * @return float[]
	 */
	private static function getRatesStructure(\structure\Structure $eStructure): array {

		$rates = array_filter(\product\ProductSetting::getVatRates($eStructure), fn(int|float|null $rate) => $rate !== NULL);

		return array_values(array_map(fn(int|float $rate) => (float)$rate, $rates));

	}

	/**
	 * Une ligne dont le taux reste inconnu garde son montant sur un état TTC, avec une TVA nulle et sans
	 * taux (`DocumentLib::isVatUnprinted()`) : sa TVA suit le produit associé, et une ligne sans produit se
	 * corrige à l'écran (décidé le 2026-11-05). Sur un état hors taxes, elle n'a aucun TTC : sans taux, rien
	 * ne ramène son montant au TTC. Une commande ordinaire garde alors son montant HT à part
	 * (`$excludingVatPrinted`, `amountExcludingVatPrinted`), et son TTC se calcule au taux du produit associé
	 * (`DocumentLib::getLinesVatProduct()`, `ImportLib::getLineVatItem()`) : `amountIncludingVat` reste du TTC.
	 */
	private static function fillAmountsOrder(\Collection $cLine, array $amounts, string $taxes, bool $excludingVatPrinted): void {

		[$amountMin, $amountMax] = Line::model()->getPropertyRange('amountExcludingVatPrinted');

		foreach($amounts as $position => $amount) {

			if($amount['deduced'] and $amount['rate'] === NULL and $taxes === Document::EXCLUDING) {

				if(
					$excludingVatPrinted and
					$amount['amount'] !== 0.0 and
					$amount['amount'] >= $amountMin and $amount['amount'] <= $amountMax
				) {
					$cLine[$position]['amountExcludingVatPrinted'] = $amount['amount'];
				}

				continue;

			}

			$amountIncludingVat = ($taxes === Document::EXCLUDING) ? round($amount['amount'] + $amount['vat'], 2) : $amount['amount'];

			if(
				$amountIncludingVat === 0.0 or
				self::acceptAmounts($amountIncludingVat, $amount['vat'], $amount['rate']) === FALSE
			) {
				continue;
			}

			$cLine[$position]->merge([
				'amountIncludingVat' => $amountIncludingVat,
				'vatAmount' => $amount['vat'],
				'vatRate' => $amount['rate'],
				'vatDeduced' => $amount['deduced'],
			]);

		}

	}

	/**
	 * Une valeur hors des colonnes ne peut être qu'une lecture fautive. Elle est écartée plutôt que
	 * levée (R-08) : une erreur d'écriture ferait rejouer toute la lecture par la file, OCR et modèle
	 * compris.
	 */
	private static function acceptAmounts(float $amountIncludingVat, ?float $vat, ?float $rate): bool {

		[$amountMin, $amountMax] = Line::model()->getPropertyRange('amountIncludingVat');
		[$vatMin, $vatMax] = Line::model()->getPropertyRange('vatAmount');
		[$rateMin, $rateMax] = Line::model()->getPropertyRange('vatRate');

		return (
			$amountIncludingVat >= $amountMin and $amountIncludingVat <= $amountMax and
			($vat === NULL or ($vat >= $vatMin and $vat <= $vatMax)) and
			($rate === NULL or ($rate >= $rateMin and $rate <= $rateMax))
		);

	}

	private static function getContent(float $quantity, string $printed, \Collection $cUnit): array {

		$text = MappingLib::normalize($printed);

		$fqn = array_find_key(self::UNIT_ALIASES, fn(array $aliases) => in_array($text, $aliases, TRUE));

		if($fqn === NULL) {
			return [new \product\Unit(), NULL];
		}

		$conversion = \product\UnitLib::CONVERSIONS[$fqn] ?? NULL;

		if($conversion !== NULL) {

			foreach(self::CONTENT_UNITS as $fqnContent) {

				[$family, $factor] = \product\UnitLib::CONVERSIONS[$fqnContent];

				$eUnit = $cUnit->find(fn(\product\Unit $eUnit) => $eUnit['fqn'] === $fqnContent)->first();

				if($family === $conversion[0] and $eUnit !== NULL) {
					return [$eUnit, round($quantity * $conversion[1] / $factor, 3)];
				}

			}

		}

		return [new \product\Unit(), NULL];

	}

	/**
	 * Le document lu imprime une TVA, au total ou sur ses lignes. Sans elle, il se contrôle sans TVA
	 * (CL-61) : une TVA saisie ensuite sur une ligne ne doit pas le faire passer pour un document dont la
	 * TVA totale n'est pas lue, d'où ce constat figé à la lecture plutôt que relu sur les lignes.
	 */
	public static function isVatPrinted(Document $eDocument, \Collection $cLine, \Collection $cLineRemainder): bool {

		return (
			$eDocument['vat'] !== NULL or
			round($cLine->sum('vatAmount') + $cLineRemainder->sum('vatAmount'), 2) !== 0.0
		);

	}

	/**
	 * La cause du refus d'un document lu, NULL pour une vente de la structure :
	 * - ce que le modèle reconnaît à la lecture, plusieurs ventes, un brouillon, un devis, un spécimen, un
	 *   avoir (R-41, R-42b, CL-74) ;
	 * - un document dont l'émetteur est reconnu comme autre que la structure, par un SIREN imprimé qui
	 *   n'est pas le sien, ou dont le client imprimé est la structure elle-même : c'est un achat (R-42).
	 *   Un émetteur qui ne se reconnaît pas, faute de SIREN, n'est pas refusé : l'écran demande de
	 *   confirmer qu'il est bien la structure. Un état de dépôt-vente (`$consignment`, `isConsignment()`) n'est
	 *   jamais un achat par ses parties : le magasin l'imprime sous son en-tête et son SIREN, et la structure y est le client
	 *   des frais qu'il retient ;
	 * - une facture déposée en photos, qui ne s'importe qu'en PDF (R-41b) ;
	 * - un rapport de balance ou de caisse imprimé sans remise à zéro (rapport X) : ses ventes reviendront
	 *   dans le rapport de clôture de la période, et l'importer les compterait deux fois (décidé le
	 *   2026-10-11). Un rapport qui n'en dit rien passe, faute de quoi toute balance qui n'imprime pas la
	 *   mention serait refusée.
	 */
	public static function getRefusal(Document $eDocument, \structure\Structure $eStructure, string $nature, ?bool $closed, bool $isPdf, bool $consignment): ?string {

		if(array_key_exists($nature, self::REFUSALS)) {
			return self::REFUSALS[$nature];
		}

		// Un achat se dit avant une facture en photos ou un rapport non clôturé : redéposer n'aurait aucun sens pour lui
		$siren = $eStructure->siren();

		if($siren !== NULL and $consignment === FALSE) {

			$sirenSeller = $eDocument['seller']['siren'] ?? NULL;
			$sirenBuyer = $eDocument['buyer']['siren'] ?? NULL;

			if(
				($sirenSeller !== NULL and $sirenSeller !== $siren) or
				$sirenBuyer === $siren
			) {
				return Document::PURCHASE;
			}

		}

		if($eDocument['type'] === Document::INVOICE and $isPdf === FALSE) {
			return Document::PHOTO_INVOICE;
		}

		if($closed === FALSE) {
			return Document::NOT_CLOSED;
		}

		return NULL;

	}

	/**
	 * Ce que l'écran demande sur l'émetteur d'une facture lue, que `getRefusal()` n'a pas refusée (R-42,
	 * CL-83) : FALSE quand l'émetteur ne se reconnaît pas comme la structure sans pour autant s'en
	 * distinguer, NULL quand il n'y a rien à demander. Deux cas :
	 * - un émetteur sans SIREN dont le nom n'est ni le nom ni la raison sociale de la structure ;
	 * - un émetteur qui imprime un SIREN alors que la structure n'en a pas : `getRefusal()` ne peut pas
	 *   les comparer, et un SIREN imprimé ne vaut pas reconnaissance.
	 * Décidé ici, une fois, et non à l'affichage : un renommage de la structure ne fait ni apparaître
	 * ni disparaître la question sur un document déjà lu. Un ticket de balance ou de caisse ne la pose
	 * pas, son en-tête étant celui de la structure qui l'a imprimé sur sa propre balance ou sa caisse.
	 */
	public static function getSellerConfirmed(Document $eDocument, \structure\Structure $eStructure): ?bool {

		if($eDocument['type'] !== Document::INVOICE) {
			return NULL;
		}

		$sirenSeller = $eDocument['seller']['siren'] ?? NULL;

		if($sirenSeller !== NULL) {
			return ($eStructure->siren() === NULL) ? FALSE : NULL;
		}

		$name = $eDocument['seller']['name'] ?? NULL;

		if($name === NULL) {
			return FALSE;
		}

		$names = array_map(
			fn(string $name) => MappingLib::normalize($name),
			array_filter([$eStructure['name'], $eStructure['legalName']], fn(?string $name) => $name !== NULL)
		);

		return in_array(MappingLib::normalize($name), $names, TRUE) ? NULL : FALSE;

	}

	public static function isOther(?array $reading): bool {

		return (
			$reading !== NULL and
			($reading['type'] === NULL or array_key_exists($reading['type'], self::TYPES) === FALSE) and
			$reading['nature'] === 'vente' and
			($reading['conversation'] === FALSE or $reading['articles'] !== [])
		);

	}

	private static function getCatalog(\structure\Structure $eStructure, \Collection $cMapping): \Collection {

		// La lecture ne s'en sert que pour un document OTHER, dont l'exclusion borne le catalogue
		$cProduct = MappingLib::applyProducts(\product\Product::model(), $eStructure, new Document(['type' => Document::OTHER]))
			->select([
				'id', 'name', 'variety', 'frozen', 'variants', 'profile', 'vat', 'privatePrice', 'proPrice',
				'unit' => ['fqn', 'singular'],
			])
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

		if($cProduct->count() <= self::OTHER_CATALOG) {
			return $cProduct;
		}

		$ids = $cProduct->getIds();

		$mapped = array_fill_keys($ids, FALSE);
		$sold = array_fill_keys($ids, 0);

		foreach($cMapping as $eMapping) {
			if($eMapping['product']->notEmpty() and $cProduct->offsetExists($eMapping['product']['id'])) {
				$mapped[$eMapping['product']['id']] = TRUE;
			}
		}

		$cItem = \selling\Item::model()
			->select([
				'product',
				'sold' => new \Sql('COUNT(*)', 'int'),
			])
			->whereStructure($eStructure)
			->whereDeliveredAt('>=', date('Y-m-d', \Clock::shift('-12 months')))
			->whereProduct('!=', NULL)
			->group('product')
			->getCollection();

		foreach($cItem as $eItem) {
			if($cProduct->offsetExists($eItem['product']['id'])) {
				$sold[$eItem['product']['id']] = $eItem['sold'];
			}
		}

		$ids = array_filter($ids, fn(int $id) => $mapped[$id] or $sold[$id] > 0);

		usort($ids, fn(int $id, int $idOther) => [$mapped[$idOther], $sold[$idOther]] <=> [$mapped[$id], $sold[$id]]);

		$cProductKept = new \Collection();

		foreach(array_slice($ids, 0, self::OTHER_CATALOG) as $id) {
			$cProductKept[$id] = $cProduct[$id];
		}

		return $cProductKept;

	}

	private static function getDateConversation(?string $date, ?string $phrase): ?string {

		if($date === NULL or $phrase === NULL) {
			return $date;
		}

		$days = array_values(array_intersect(self::DAYS, explode(' ', MappingLib::normalize($phrase))));

		if(count($days) !== 1) {
			return $date;
		}

		$offset = (array_search($days[0], self::DAYS, TRUE) + 1 - (int)date('N', strtotime($date)) + 7) % 7;

		if($offset > 3) {
			$offset -= 7;
		}

		return date('Y-m-d', strtotime($date.' '.$offset.' days'));

	}

	/**
	 * L'écart entre le total imprimé d'un ticket et la somme de ses articles, tels que `write()` les
	 * écrit (`getLinesRead()`), NULL sans total lu.
	 */
	private static function getGap(array $reading, \Collection $cUnit): ?float {

		$total = self::getAmount($reading['total']);

		if($total === NULL) {
			return NULL;
		}

		return round($total - self::getLinesRead($reading, $cUnit)->sum('amountIncludingVat'), 2);

	}

	/**
	 * Les lignes d'une lecture, telles que `write()` les écrit : les articles d'une balance remis dans
	 * l'ordre du ticket et leurs numéros coupés réparés, chacun ramené au TTC par la base et la
	 * ventilation de TVA lues (`getLines()`).
	 */
	private static function getLinesRead(array $reading, \Collection $cUnit): \Collection {

		$articles = ($reading['type'] === 'balance') ? self::repairNumbersCut(self::sortPhotos($reading['articles'])) : $reading['articles'];

		return self::getLines($articles, $cUnit, self::getTaxes($reading), self::getVatRatesRead($reading) ?? []);

	}

	private static function getTaxes(array $reading): string {
		return ($reading['base'] === 'ht') ? Document::EXCLUDING : Document::INCLUDING;
	}

	/**
	 * La ventilation de TVA lue, réparée par `repairVatRates()` quand sa TVA est mal lue.
	 */
	private static function getVatRatesRead(array $reading): ?array {
		return self::repairVatRates(self::getVatRates($reading['tva_par_taux']), self::getAmount($reading['total']), self::getTaxes($reading));
	}

	/**
	 * Les lignes du document, dans l'ordre de lecture, chacune ramenée à son montant TTC et à sa TVA, la
	 * forme qu'importe `ImportLib` quelle que soit la base imprimée (R-45). Une ligne vue sur deux photos
	 * qui se chevauchent n'est gardée qu'une fois (R-06). Deux lignes identiques sur la même photo sont
	 * deux ventes, un ticket de caisse pouvant imprimer deux fois le même article : une ligne n'est
	 * gardée que tant qu'aucune photo n'en porte plus. Une ligne numérotée se reconnaît à son numéro et à
	 * son montant (`isSameLine()`), le libellé d'une ligne coupée au bord d'une photo se lisant souvent de
	 * travers (« Corandre » pour « Coriandre ») ; les deux lectures n'en font qu'une, qui garde de chacune
	 * ce qu'elle a lu de plus complet (`merge()`). Une ligne sans numéro se reconnaît aussi à son libellé.
	 * Une ligne à zéro en quantité et en montant n'est pas reprise (R-09). Une ligne que le document imprime
	 * sans libellé l'est, sous « Article sans libellé », pour que les articles retombent sur le total ; ce
	 * libellé ne se pose qu'après le rattachement, pour qu'un libellé lu sur l'autre photo l'emporte.
	 *
	 * @param array[] $vatRates la ventilation imprimée, celle de `getVatRates()`
	 */
	public static function getLines(array $articles, \Collection $cUnit, string $taxes = Document::INCLUDING, array $vatRates = []): \Collection {

		$lines = [];
		$keptByKey = [];
		$countByPhoto = [];

		foreach($articles as $article) {

			$number = self::getArticleNumber($article['numero']);
			$label = self::getLabel($article['libelle']);
			[$quantity, $unit, $passages] = self::getQuantityPrinted($article);
			$amount = round((float)$article['montant'], 2);

			if($quantity === 0.0 and $amount === 0.0) {
				continue;
			}

			$line = [
				'number' => $number,
				'label' => $label,
				'quantity' => $quantity,
				'unite' => $unit,
				'passages' => $passages,
				'amount' => $amount,
				'vat' => ($article['tva'] === NULL) ? NULL : round((float)$article['tva'], 2),
				'rate' => ($article['taux'] === NULL) ? NULL : round((float)$article['taux'], 2),
				'photo' => (int)$article['photo'],
			];

			$key = ($number !== NULL) ? $number : '|'.mb_strtolower($label).'|'.$quantity.'|'.$amount;

			$countByPhoto[$key][$line['photo']] = ($countByPhoto[$key][$line['photo']] ?? 0) + 1;
			$occurrence = $countByPhoto[$key][$line['photo']];

			$position = $keptByKey[$key][$occurrence - 1] ?? NULL;

			if(
				$position !== NULL and
				$lines[$position]['photo'] !== $line['photo'] and
				self::isSameLine($lines[$position], $line)
			) {
				$lines[$position] = self::merge($lines[$position], $line);
				continue;
			}

			$keptByKey[$key][] = count($lines);
			$lines[] = $line;

		}

		$lines = self::fillVat($lines, $taxes, $vatRates);

		[, $quantityMax] = Line::model()->getPropertyRange('quantity');

		$cLine = new \Collection();

		foreach($lines as $line) {

			$amountIncludingVat = ($taxes === Document::EXCLUDING) ? round($line['amount'] + $line['vat'], 2) : $line['amount'];

			if(
				abs($line['quantity']) > $quantityMax or
				self::acceptAmounts($amountIncludingVat, $line['vat'], $line['rate']) === FALSE
			) {
				continue;
			}

			$cLine[] = new Line([
				'position' => $cLine->count(),
				'number' => $line['number'],
				'label' => mb_substr(($line['label'] === '') ? new LineUi()->getLabelEmpty() : $line['label'], 0, 255),
				// La colonne refuse une quantité négative ; le signe n'entre pas dans le contrôle, qui porte
				// sur les montants (R-08).
				'quantity' => abs($line['quantity']),
				'unit' => self::getUnit($line['unite'], $cUnit),
				'unitPrinted' => self::getUnitPrinted($line['unite']),
				'amountIncludingVat' => $amountIncludingVat,
				'vatAmount' => $line['vat'],
				'vatRate' => $line['rate'],
				'vatDeduced' => $line['deduced'],
				'quantityPassages' => $line['passages'],
				'product' => new \product\Product(),
				'free' => FALSE,
			]);

		}

		return $cLine;

	}

	/**
	 * La quantité d'un article, son unité, et si elle est tirée du nombre de passages. Un rapport de
	 * balance imprime le nombre de pièces et le poids dans deux colonnes, et un article vendu à la pièce
	 * n'a pas de poids : il se vend alors en pièces, sans l'unité de la colonne du poids, que la lecture
	 * lui prête souvent (« Aromatique », 4 pièces, ticket de la structure 7 du 12/10/2026). Une balance
	 * sans colonne de pièces n'imprime sous un article vendu à la pièce que son nombre de passages
	 * (« OPER », rapport du 28/10/2026) : il fait la quantité, à vérifier, un passage
	 * pouvant compter plusieurs pièces.
	 *
	 * @return array{0: float, 1: ?string, 2: bool}
	 */
	private static function getQuantityPrinted(array $article): array {

		$quantity = round((float)$article['quantite'], 3);
		$pieces = ($article['pieces'] === NULL) ? 0.0 : round((float)$article['pieces'], 3);

		if($quantity === 0.0 and $pieces > 0.0) {
			return [$pieces, NULL, FALSE];
		}

		$weight = self::getQuantityWeighed($article);

		if($weight !== NULL) {
			return [$weight, 'kg', FALSE];
		}

		if($quantity === 0.0 and $article['pieces'] === NULL and $article['passages'] !== NULL) {
			return [round((float)$article['passages'], 3), NULL, TRUE];
		}

		return [$quantity, $article['unite'], FALSE];

	}

	/**
	 * Le poids d'une ligne qui l'imprime dans une colonne à part de sa quantité, en kg, quand cette
	 * quantité vaut 0 ou n'est pas imprimée : un tableur de ventes compte un article à la pièce dans
	 * « Quantité » et pèse un article au kilo dans « Poids Net », en laissant l'autre colonne à 0
	 * (commande du 13/11/2026). Une ligne qui imprime les deux garde sa quantité.
	 * Le poids n'est pas exigé d'un relevé (`ReaderLib`) : absent, il vaut null.
	 */
	private static function getQuantityWeighed(array $article): ?float {

		$weight = ($article['poids'] ?? NULL) === NULL ? 0.0 : round((float)$article['poids'], 3);

		if(
			$weight === 0.0 or
			($article['quantite'] !== NULL and round((float)$article['quantite'], 3) !== 0.0)
		) {
			return NULL;
		}

		return $weight;

	}

	/**
	 * Le numéro de la première ligne d'une photo, coupée par le bord du cadre, se lit souvent avec un
	 * chiffre en moins (« 4 » pour « 45 », ticket de la structure 7 du 12/10/2026) : elle ne se
	 * rattacherait pas à la même ligne, entière sur la photo précédente, et compterait deux fois. Elle
	 * reprend le numéro de cette ligne quand les deux lisent le même montant et que ce numéro contient le
	 * sien, sauf si la photo précédente porte déjà une ligne de son numéro et de ce montant. Le même
	 * numéro peut désigner un autre article sur la photo précédente (« 4 », l'Aubergine), le montant les
	 * distingue. Un numéro plus long ne se répare pas : sur un ticket qui monte, « 80 » après « 8 » est
	 * l'article suivant. La ligne la plus basse de la photo précédente l'emporte, c'est elle que le
	 * chevauchement répète. Le libellé de la ligne coupée est lu de travers comme son numéro (« Avocat »
	 * pour « Melon ») : il est retiré, et la ligne prend celui de la photo précédente en s'y rattachant.
	 */
	public static function repairNumbersCut(array $articles): array {

		$photoCurrent = NULL;
		$articlesPhoto = [];

		foreach($articles as $key => $article) {

			$photo = (int)$article['photo'];

			if($photo !== $photoCurrent) {

				$number = self::getArticleNumber($article['numero']);
				$amount = round((float)$article['montant'], 2);

				$articlesAmountSame = array_filter($articlesPhoto, fn(array $articleBefore) => (
					round((float)$articleBefore['montant'], 2) === $amount and
					self::getArticleNumber($articleBefore['numero']) !== NULL
				));

				$numbersAmountSame = array_map(fn(array $articleBefore) => self::getArticleNumber($articleBefore['numero']), $articlesAmountSame);

				if(
					$number !== NULL and
					$amount !== 0.0 and
					in_array($number, $numbersAmountSame, TRUE) === FALSE
				) {

					foreach(array_reverse($numbersAmountSame) as $numberBefore) {

						if(str_contains($numberBefore, $number)) {
							$articles[$key]['numero'] = $numberBefore;
							$articles[$key]['libelle'] = '';
							break;
						}

					}

				}

				$photoCurrent = $photo;
				$articlesPhoto = [];

			}

			$articlesPhoto[] = $articles[$key];

		}

		return $articles;

	}

	/**
	 * Les articles d'un rapport de balance, photo par photo dans l'ordre du ticket, quel que soit l'ordre
	 * du dépôt : une balance imprime ses articles par numéro croissant, sauf parfois les derniers
	 * (« 85, 500, 860, 700, 100 »), donc une photo passe derrière celle dont la médiane des numéros est
	 * plus petite que la sienne. La médiane résiste aux deux écarts : la fin du rapport, et une ligne
	 * coupée en haut d'une photo qui se lit avec un chiffre en moins (« 4 » pour « 45 »). Sur un nombre
	 * pair de numéros, c'est la valeur haute du milieu qui compte, pas la moyenne : une photo de fin de
	 * rapport qui ne porte que « 700, 100 » vaut 700 et reste derrière celle de « 85, 500, 860 ». Les articles
	 * d'une photo gardent leur ordre, et le dépôt reste tel quel dès qu'une photo n'imprime aucun
	 * numéro entier.
	 */
	public static function sortPhotos(array $articles): array {

		$photos = array_values(array_unique(array_map(fn(array $article) => (int)$article['photo'], $articles)));
		$numbersByPhoto = array_fill_keys($photos, []);

		foreach($articles as $article) {

			$number = self::getArticleNumber($article['numero']);

			if($number !== NULL and ctype_digit($number)) {
				$numbersByPhoto[(int)$article['photo']][] = (int)$number;
			}

		}

		if(in_array([], $numbersByPhoto, TRUE)) {
			return $articles;
		}

		$medianByPhoto = array_map(function(array $numbers) {
			sort($numbers);
			return $numbers[intdiv(count($numbers), 2)];
		}, $numbersByPhoto);

		$positionByPhoto = array_flip($photos);

		usort($articles, fn(array $article, array $articleOther) => [
			$medianByPhoto[(int)$article['photo']],
			$positionByPhoto[(int)$article['photo']],
		] <=> [
			$medianByPhoto[(int)$articleOther['photo']],
			$positionByPhoto[(int)$articleOther['photo']],
		]);

		return $articles;

	}

	/**
	 * Deux lectures du même numéro sur deux photos sont la même ligne quand elles lisent le même montant :
	 * la quantité peut différer, une photo lisant le nombre de pièces et l'autre le poids d'un article
	 * imprimé sur deux lignes. Sinon, elles le sont quand ni leur quantité ni leur montant ne se
	 * contredisent : une ligne coupée au bord d'une photo peut n'en avoir lu qu'un, l'autre à zéro. Deux
	 * montants lus et différents sont deux ventes du même article.
	 */
	private static function isSameLine(array $line, array $lineOther): bool {

		if(
			$line['number'] !== NULL and
			$line['amount'] !== 0.0 and
			$line['amount'] === $lineOther['amount']
		) {
			return TRUE;
		}

		foreach(['quantity', 'amount'] as $property) {

			if(
				$line[$property] !== 0.0 and
				$lineOther[$property] !== 0.0 and
				$line[$property] !== $lineOther[$property]
			) {
				return FALSE;
			}

		}

		return (
			$line['number'] !== NULL or
			mb_strtolower($line['label']) === mb_strtolower($lineOther['label'])
		);

	}

	/**
	 * Les deux lectures d'une même ligne n'en font qu'une, qui garde de chacune ce qu'elle a lu de plus
	 * complet : le libellé le plus long, une coupure faisant perdre des lettres et non en ajouter, la
	 * quantité et le montant lus, la TVA quand une seule lecture la donne. L'unité suit la quantité
	 * gardée : deux quantités lues et différentes, des pièces sur une photo et un poids sur l'autre,
	 * gardent celle de la première lecture avec son unité. Une quantité tirée des passages cède devant une
	 * quantité lue, quel que soit l'ordre des photos : le poids ou les pièces imprimés font foi.
	 */
	private static function merge(array $line, array $lineOther): array {

		if(mb_strlen($lineOther['label']) > mb_strlen($line['label'])) {
			$line['label'] = $lineOther['label'];
		}

		if(
			$line['quantity'] === 0.0 or (
				$line['passages'] and
				$lineOther['passages'] === FALSE and
				$lineOther['quantity'] !== 0.0
			)
		) {
			$line['quantity'] = $lineOther['quantity'];
			$line['unite'] = $lineOther['unite'];
			$line['passages'] = $lineOther['passages'];
		} else if($line['quantity'] === $lineOther['quantity']) {
			$line['unite'] ??= $lineOther['unite'];
		}

		if($line['amount'] === 0.0) {
			$line['amount'] = $lineOther['amount'];
		}

		foreach(['vat', 'rate'] as $property) {
			$line[$property] ??= $lineOther[$property];
		}

		return $line;

	}

	/**
	 * Les articles « Divers », sans produit, qui complètent les lignes lues jusqu'au total du document :
	 * un par taux de la ventilation imprimée dont les lignes de ce taux n'atteignent pas la base
	 * augmentée de sa TVA, ou un seul pour l'écart au total quand le document n'imprime pas de
	 * ventilation. Un document qui n'imprime aucun article, comme un rapport de balance réduit à ses
	 * totaux, se vend ainsi tout entier en « Divers ». Une base que le document n'imprime pas se déduit
	 * de la TVA et du taux, ce qui ne se peut pas à 0 % : le taux n'est alors pas complété. Un écart
	 * négatif, des lignes qui dépassent le total, reste à la vérification : il dit une lecture fautive
	 * qu'aucune ligne ajoutée ne corrigerait.
	 *
	 * @param array[]|null $vatRates la ventilation imprimée, celle de `getVatRates()`
	 */
	public static function getLinesRemainder(\structure\Structure $eStructure, Document $eDocument, \Collection $cLine): \Collection {

		[$amountMin, $amountMax] = Line::model()->getPropertyRange('amountIncludingVat');
		[$vatMin, $vatMax] = Line::model()->getPropertyRange('vatAmount');
		[$rateMin, $rateMax] = Line::model()->getPropertyRange('vatRate');

		$remainders = [];

		if($eDocument['vatRates'] === NULL) {

			// Sans TVA lue, celle du reste ne se connaît pas : le compléter à 0 % la fausserait sans rien dire
			if(
				$eDocument['amountIncludingVat'] !== NULL and
				($eDocument['vat'] !== NULL or $eStructure->hasVat() === FALSE)
			) {
				$remainders[] = [
					'amount' => round($eDocument['amountIncludingVat'] - $cLine->sum('amountIncludingVat'), 2),
					'vat' => round(($eDocument['vat'] ?? 0.0) - $cLine->sum('vatAmount'), 2),
					'rate' => NULL,
				];
			}

		} else {

			foreach($eDocument['vatRates'] as $vatRate) {

				if($vatRate['base'] !== NULL) {
					$base = $vatRate['base'];
				} else if($vatRate['rate'] !== 0.0) {
					$base = round($vatRate['vat'] * 100 / $vatRate['rate'], 2);
				} else {
					continue;
				}

				$cLineRate = $cLine->find(fn(Line $eLine) => DocumentLib::getRate($eStructure, $eLine) === (float)$vatRate['rate']);

				$remainders[] = [
					'amount' => round($base + $vatRate['vat'] - $cLineRate->sum('amountIncludingVat'), 2),
					'vat' => round($vatRate['vat'] - $cLineRate->sum('vatAmount'), 2),
					'rate' => $vatRate['rate'],
				];

			}

			// Une ligne dont le taux ne se rapporte à aucun taux imprimé n'est décomptée d'aucun : les restes
			// par taux la refont et dépassent le total, et un reste unique mêlerait des taux. Rien ne se
			// complète alors, la ligne et l'écart restent à corriger à la vérification. Un article offert ne
			// pèse dans aucun reste, son taux n'y change rien
			$rates = array_map(fn(array $vatRate) => (float)$vatRate['rate'], $eDocument['vatRates']);

			if($cLine->find(fn(Line $eLine) => (
				$eLine['amountIncludingVat'] !== 0.0 and
				in_array(DocumentLib::getRate($eStructure, $eLine), $rates, TRUE) === FALSE
			))->notEmpty()) {
				$remainders = [];
			}

		}

		// La TVA des lignes, calculée ligne à ligne, peut dépasser de quelques centimes celle qui est imprimée :
		// le reste du montant se complète quand même, sans TVA
		foreach($remainders as $key => $remainder) {
			$remainders[$key]['vat'] = max(0.0, $remainder['vat']);
		}

		// Une valeur hors des colonnes ne peut être qu'une lecture fautive, écartée comme dans `getLines()`
		$remainders = array_values(array_filter($remainders, fn(array $remainder) => (
			$remainder['amount'] > 0.0 and $remainder['amount'] >= $amountMin and $remainder['amount'] <= $amountMax and
			$remainder['vat'] >= $vatMin and $remainder['vat'] <= $vatMax and
			($remainder['rate'] === NULL or ($remainder['rate'] >= $rateMin and $remainder['rate'] <= $rateMax))
		)));

		$cLineRemainder = new \Collection();

		foreach($remainders as $remainder) {

			$cLineRemainder[] = new Line([
				'position' => $cLine->count() + $cLineRemainder->count(),
				'number' => NULL,
				'label' => new LineUi()->getLabelRemainder(count($remainders) > 1 ? $remainder['rate'] : NULL),
				'quantity' => 1.0,
				'unit' => new \product\Unit(),
				'unitPrinted' => NULL,
				'amountIncludingVat' => $remainder['amount'],
				'vatAmount' => $remainder['vat'],
				'vatRate' => $remainder['rate'],
				// Le reste imprimé du taux, pas une part : la répartition le retire de ce qu'elle partage
				'vatDeduced' => FALSE,
				'quantityPassages' => FALSE,
				'product' => new \product\Product(),
				'free' => TRUE,
			]);

		}

		return $cLineRemainder;

	}

	/**
	 * La TVA de chaque ligne lue qui n'en imprime pas (une facture ou un ticket de caisse sans colonne de
	 * TVA), par `shareVat()`.
	 *
	 * @param array[] $lines
	 * @param array[] $vatRates
	 * @return array[]
	 */
	public static function fillVat(array $lines, string $taxes, array $vatRates): array {

		// Une facture hors taxes qui imprime sa ventilation n'a pas besoin de la TVA de ses lignes, et
		// c'est là que le modèle se trompe : la colonne « TVA » de Henrri imprime le taux (« 20,00 »),
		// qu'il recopie en montant (lecture réelle du 06/10/2026, `Read.t.php`). La ventilation fait foi
		// (R-23) et se répartit sur toutes les lignes de chaque taux.
		if($taxes === Document::EXCLUDING and $vatRates !== []) {
			foreach($lines as $position => $line) {
				$lines[$position]['vat'] = NULL;
			}
		}

		return self::shareVat($lines, $taxes, $vatRates);

	}

	/**
	 * La TVA de chaque ligne qui n'en porte pas (`vat` à NULL), marquée `deduced`. Le taux d'une ligne
	 * est celui qu'elle imprime, ou le seul de la ventilation. La TVA de chaque taux de la ventilation
	 * imprimée est répartie sur les lignes de ce taux au prorata de leur montant, au centime, le reste
	 * allant à la dernière, pour que la somme retombe sur la TVA imprimée (R-45). Sans ventilation, elle
	 * se calcule depuis le taux de la ligne. Une ligne dont le taux reste inconnu garde une TVA nulle :
	 * son taux apparent ne désigne alors rien, et l'écran la donne à corriger (R-22). La lecture la
	 * joue une fois, chaque correction des lignes la rejoue (`LineLib::shareVat()`).
	 *
	 * @param array[] $lines
	 * @param array[] $vatRates
	 * @return array[]
	 */
	public static function shareVat(array $lines, string $taxes, array $vatRates): array {

		$rateSingle = (count($vatRates) === 1) ? $vatRates[0]['rate'] : NULL;

		$positionsByRate = [];
		$vatPrintedByRate = [];
		$amountByRate = [];

		foreach($lines as $position => $line) {

			$lines[$position]['deduced'] = ($line['vat'] === NULL);

			$rate = $line['rate'] ?? $rateSingle;

			if($rate !== NULL) {
				$amountByRate[(string)$rate] = ($amountByRate[(string)$rate] ?? 0.0) + $line['amount'];
			}

			// Une ligne qui imprime sa TVA en porte déjà sa part dans la ventilation : seul le reste se
			// répartit sur les lignes du même taux qui n'en impriment pas
			if($line['vat'] !== NULL) {

				if($rate !== NULL) {
					$vatPrintedByRate[(string)$rate] = ($vatPrintedByRate[(string)$rate] ?? 0.0) + $line['vat'];
				}

				continue;

			}

			$lines[$position]['rate'] ??= $rateSingle;
			$rate = $lines[$position]['rate'];

			if($rate === NULL) {
				$lines[$position]['vat'] = 0.0;
				continue;
			}

			$positionsByRate[(string)$rate][] = $position;

			$lines[$position]['vat'] = self::getVatFromRate($line['amount'], $rate, $taxes);

		}

		foreach($vatRates as $vatRate) {

			$positions = $positionsByRate[(string)$vatRate['rate']] ?? [];
			$base = array_sum(array_map(fn(int $position) => $lines[$position]['amount'], $positions));

			if($positions === [] or $base === 0.0) {
				continue;
			}

			// Des lignes qui n'atteignent pas le montant imprimé du taux n'en portent pas toute la TVA :
			// chacune garde celle de son taux, et le « Divers » de `getLinesRemainder()` prend le reste
			if($vatRate['base'] !== NULL) {

				$amountPrinted = ($taxes === Document::EXCLUDING) ? $vatRate['base'] : $vatRate['base'] + $vatRate['vat'];

				if(round($amountByRate[(string)$vatRate['rate']], 2) < round($amountPrinted, 2)) {
					continue;
				}

			}

			$vatToShare = round($vatRate['vat'] - ($vatPrintedByRate[(string)$vatRate['rate']] ?? 0.0), 2);
			$remaining = $vatToShare;

			foreach($positions as $index => $position) {

				$vat = ($index === array_key_last($positions)) ?
					round($remaining, 2) :
					round($vatToShare * $lines[$position]['amount'] / $base, 2);

				$lines[$position]['vat'] = $vat;
				$remaining -= $vat;

			}

		}

		return $lines;

	}

	/**
	 * La TVA d'un montant à son taux : `$amount` est hors taxes pour un document hors taxes, TTC sinon.
	 */
	public static function getVatFromRate(float $amount, float $rate, string $taxes): float {

		return match($taxes) {
			Document::EXCLUDING => round($amount * $rate / 100, 2),
			Document::INCLUDING => round($amount - $amount / (1 + $rate / 100), 2),
		};

	}

	/**
	 * La ventilation de la TVA imprimée, un taux par entrée, NULL quand le document n'en imprime pas.
	 *
	 * @return array{rate: float, base: ?float, vat: float}[]|null
	 */
	/**
	 * La ventilation d'un document TTC à un seul taux dont la TVA est mal lue, réparée par le calcul : la
	 * base, le taux et le total en donnent deux mesures, `total − base` et `base × taux`, qui doivent
	 * s'accorder au centime près avant de remplacer la TVA lue. Ticket du 11/10/2026 : 68,60 lu pour 63,60
	 * imprimé, sur une base de 1 156,27 et un total de 1 219,87. Hors de ce cas, la ventilation est rendue
	 * telle quelle, et l'écart qui reste se montre à la vérification.
	 */
	public static function repairVatRates(?array $vatRates, ?float $total, string $taxes): ?array {

		if(
			$vatRates === NULL or
			count($vatRates) !== 1 or
			$total === NULL or
			$taxes !== Document::INCLUDING or
			$vatRates[0]['base'] === NULL
		) {
			return $vatRates;
		}

		['rate' => $rate, 'base' => $base, 'vat' => $vat] = $vatRates[0];

		$vatByTotal = round($total - $base, 2);

		if(
			abs($vatByTotal - $vat) < 0.005 or
			abs($vatByTotal - $base * $rate / 100) > 0.02
		) {
			return $vatRates;
		}

		$vatRates[0]['vat'] = $vatByTotal;

		return $vatRates;

	}

	private static function getVatRates(array $vatRates): ?array {

		$rates = [];

		foreach($vatRates as $vatRate) {
			$rates[] = [
				'rate' => round((float)$vatRate['taux'], 2),
				'base' => is_numeric($vatRate['base'] ?? NULL) ? round((float)$vatRate['base'], 2) : NULL,
				'vat' => round((float)$vatRate['tva'], 2),
			];
		}

		return ($rates === []) ? NULL : $rates;

	}

	/**
	 * Une partie imprimée, émetteur ou client, aux clés de la colonne, NULL quand rien n'en est lu. Le
	 * SIREN se lit dans un SIREN comme dans un SIRET, dont il est le début, et seulement sur neuf chiffres.
	 * Le SIRET n'est gardé que sur quatorze : c'est lui qui pré-remplit le client créé depuis la facture
	 * (R-47), et un SIREN n'en est pas un. Un numéro dont la clé de Luhn est fausse n'est pas gardé : un
	 * chiffre mal lu ferait refuser la vente comme un achat (R-42) et pré-remplirait un SIRET qui
	 * n'existe pas. Un SIRET dont seul le numéro d'établissement est faux garde son SIREN, et un SIREN faux
	 * emporte son SIRET, dont la clé peut tomber juste par hasard.
	 *
	 * @return array{name: ?string, siren: ?string, siret: ?string, vat: ?string, address: ?string, postcode: ?string, city: ?string, email: ?string}|null
	 */
	private static function getParty(?array $party): ?array {

		if($party === NULL) {
			return NULL;
		}

		$digits = preg_replace('/[^0-9]/', '', (string)($party['siren'] ?? ''));
		$siren = substr($digits, 0, 9);

		if(
			(strlen($digits) !== 9 and strlen($digits) !== 14) or
			\taxReturn\TaxReturnLib::checkSirenKey($siren) === FALSE
		) {
			$siren = NULL;
		}

		$value = [
			'name' => self::getText($party['nom'] ?? NULL),
			'siren' => $siren,
			'siret' => ($siren !== NULL and strlen($digits) === 14 and \taxReturn\TaxReturnLib::checkSiretKey($digits)) ? $digits : NULL,
			'vat' => self::getText($party['tva'] ?? NULL),
			'address' => self::getText($party['adresse'] ?? NULL),
			'postcode' => self::getText($party['code_postal'] ?? NULL),
			'city' => self::getText($party['ville'] ?? NULL),
			'email' => self::getText($party['email'] ?? NULL),
		];

		return (array_filter($value, fn(?string $text) => $text !== NULL) === []) ? NULL : $value;

	}

	public static function getText(mixed $text, int $length = 255): ?string {

		if(is_string($text) === FALSE) {
			return NULL;
		}

		$text = trim($text);

		return ($text === '') ? NULL : mb_substr($text, 0, $length);

	}

	/**
	 * Une date imprimée, rendue par le modèle en AAAA-MM-JJ, NULL quand elle n'en est pas une.
	 */
	private static function getDocumentDate(?string $date): ?string {

		if($date === NULL or preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $date, $match) !== 1) {
			return NULL;
		}

		return checkdate((int)$match[2], (int)$match[3], (int)$match[1]) ? $date : NULL;

	}

	/**
	 * Une date proposée pour la vente, que l'import refuserait à venir.
	 */
	private static function getPastDate(?string $date): ?string {

		return ($date === NULL or $date > \Clock::date()) ? NULL : $date;

	}

	/**
	 * Les écritures d'une unité imprimée qui ne se lisent pas dans les noms des unités de la structure,
	 * rangées par le fqn de l'unité qu'elles désignent. Une balance imprime « pcs » pour une botte
	 * comme pour une pièce : l'unité reconnue est la pièce, et `MappingLib::isCompatible()` laisse la
	 * ligne aller avec tout produit vendu à l'unité.
	 */
	const UNIT_ALIASES = [
		'kg' => ['kg', 'kgs', 'kilo', 'kilos', 'kilogramme', 'kilogrammes'],
		'gram' => ['g', 'gr', 'gramme', 'grammes'],
		'liter' => ['l', 'litre', 'litres'],
		'one' => ['pcs', 'pc', 'pce', 'pces', 'piece', 'pieces', 'p'],
	];

	/**
	 * L'unité de la structure que désigne l'unité imprimée, accents, casse et ponctuation ignorés (`MappingLib::normalize()`) :
	 * d'abord par les écritures connues (`UNIT_ALIASES`), puis par le nom que la structure donne à ses
	 * unités, au singulier, au pluriel ou en abrégé. Une unité que rien ne reconnaît laisse la ligne
	 * sans unité, et le texte imprimé reste sur la ligne (R-55b).
	 */
	public static function getUnit(?string $printed, \Collection $cUnit): \product\Unit {

		$text = ($printed === NULL) ? '' : MappingLib::normalize($printed);

		if($text === '') {
			return new \product\Unit();
		}

		foreach(self::UNIT_ALIASES as $fqn => $aliases) {

			if(in_array($text, $aliases, TRUE)) {

				$eUnit = $cUnit->find(fn(\product\Unit $eUnit) => $eUnit['fqn'] === $fqn)->first();

				if($eUnit !== NULL) {
					return $eUnit;
				}

			}

		}

		foreach($cUnit as $eUnit) {

			foreach(['singular', 'plural', 'short'] as $property) {

				if(MappingLib::normalize($eUnit[$property]) === $text) {
					return $eUnit;
				}

			}

		}

		return new \product\Unit();

	}

	/**
	 * L'unité telle qu'imprimée, gardée pour l'afficher sur une ligne qu'aucune unité de la structure
	 * ne reconnaît. Une unité plus longue que la colonne n'en est pas une : c'est une lecture fautive.
	 */
	private static function getUnitPrinted(?string $printed): ?string {

		return self::getNumber($printed, Line::model()->getPropertyRange('unitPrinted')[1]);

	}

	/**
	 * La date que porte le numéro de rapport, quand il commence par une date AAAAMMJJ valide
	 * (« 20261003001 », R-11). Une date à venir n'est pas proposée : elle serait refusée à l'import.
	 */
	public static function getDate(?string $report): ?string {

		if($report === NULL or preg_match('/^(20[0-9]{2})([0-9]{2})([0-9]{2})/', $report, $match) !== 1) {
			return NULL;
		}

		if(checkdate((int)$match[2], (int)$match[3], (int)$match[1]) === FALSE) {
			return NULL;
		}

		$date = $match[1].'-'.$match[2].'-'.$match[3];

		return ($date > \Clock::date()) ? NULL : $date;

	}

	/**
	 * Le numéro d'un article, sans les tirets ou les signes qui l'encadrent sur une balance (« - 52 - »),
	 * qu'une autre photo du même ticket peut lire nus : les deux lectures doivent porter le même numéro
	 * pour se rattacher. Les signes sont retirés avant la borne de la colonne.
	 */
	private static function getArticleNumber(?string $number): ?string {

		if($number === NULL) {
			return NULL;
		}

		$number = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', trim($number));

		if($number === '' or mb_strlen($number) > 20) {
			return NULL;
		}

		return $number;

	}

	/**
	 * Le libellé d'un article lu, sans la variante qui ne le distingue pas : la lecture rend
	 * « Article, Variante » sur un rapport de ventes par article, et « Ail, Standard » donne « Ail »,
	 * comme « Ail, Ail ». Le tri se fait ici et non à la lecture, pour que la même variante tombe
	 * sur toutes les lectures, et que le libellé retrouve sa correspondance d'un rapport à l'autre.
	 */
	private static function getLabel(string $label): string {

		$label = trim($label);
		$position = mb_strrpos($label, ',');

		if($position === FALSE) {
			return $label;
		}

		$article = trim(mb_substr($label, 0, $position));
		$variant = mb_strtolower(trim(mb_substr($label, $position + 1)));

		if(
			$article !== '' and
			($variant === mb_strtolower($article) or in_array($variant, self::VARIANTS_GENERIC, TRUE))
		) {
			return $article;
		}

		return $label;

	}

	private static function getNumber(?string $number, int $max): ?string {

		if($number === NULL) {
			return NULL;
		}

		$number = trim($number);

		if($number === '' or mb_strlen($number) > $max) {
			return NULL;
		}

		return $number;

	}

	private static function getCommission(mixed $commission): ?float {

		$amount = self::getAmount($commission);

		return ($amount === NULL or $amount === 0.0) ? NULL : abs($amount);

	}

	/**
	 * Un montant de l'en-tête, NULL quand il n'est pas imprimé ou qu'il sort des bornes de la colonne, ce
	 * qui ne peut être qu'une lecture fautive. Les cinq montants de l'en-tête ont les mêmes bornes.
	 */
	private static function getAmount(mixed $amount): ?float {

		if(is_numeric($amount) === FALSE) {
			return NULL;
		}

		$amount = round((float)$amount, 2);

		[$min, $max] = Document::model()->getPropertyRange('amountIncludingVat');

		return ($amount < $min or $amount > $max) ? NULL : $amount;

	}

	/**
	 * Le nombre de tickets clients du rapport. Un rapport qui le détaille par vendeur l'imprime sous
	 * chaque vendeur, et la lecture en rend souvent le premier pour le rapport entier (Z 00497 de la
	 * structure 7, 89 tickets lus pour 89 et 85) : un nombre qui vaut celui d'un seul vendeur cède la
	 * somme de tous. Une liste de vendeurs qui n'a pas la forme du schéma ne coûte que ce nombre, pas
	 * la lecture du rapport.
	 */
	private static function getTickets(mixed $tickets, mixed $ticketsOperators): ?int {

		$hasTicketsOperators = (
			is_array($ticketsOperators) and
			$ticketsOperators !== [] and
			array_filter($ticketsOperators, fn(mixed $ticketsOperator) => is_int($ticketsOperator) === FALSE) === []
		);

		if(
			$hasTicketsOperators and (
				$tickets === NULL or
				in_array($tickets, $ticketsOperators, TRUE)
			)
		) {
			$tickets = array_sum($ticketsOperators);
		}

		if(is_int($tickets) === FALSE) {
			return NULL;
		}

		[$min, $max] = Document::model()->getPropertyRange('tickets');

		return ($tickets < $min or $tickets > $max) ? NULL : $tickets;

	}

}
?>
