<?php
namespace bank;

class OfxParserLib {

	public static function isOfx(string $filepath): bool {

		$rawContent = file_get_contents($filepath);

		// On va chercher la balise <ofx>

		return str_contains(strtolower($rawContent), '<ofx>');

	}

	public static function extractFile(string $filepath): \DOMDocument {

		$dom = new \DOMDocument();

		$rawContent = file_get_contents($filepath);

		if(stripos($rawContent, '<?xml')) {

			// LIBXML_NONET : le fichier vient d'un upload, aucune entité externe ne doit être résolue par le réseau.
			// Ne jamais ajouter LIBXML_NOENT ici, qui réactiverait la substitution d'entités.
			$dom->loadXML(file_get_contents($filepath), LIBXML_NONET);

		} else {

			$rawContent = preg_replace('/<([A-Za-z0-9.]+)>([^<\r\n]+)/', '<\1>\2</\1>', $rawContent);

			$dom->loadHtml(
				'<?xml version="1.0" encoding="UTF-8"?>'.'<main>'.$rawContent.'</main>',
				LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOXMLDECL | LIBXML_NOBLANKS | LIBXML_NONET
			);

		}

		return $dom;

	}

	/**
	 * La date que porte une balise OFX, ou NULL si la valeur n'en est pas une.
	 *
	 * La norme impose AAAAMMJJ, suivi au besoin de l'heure et du fuseau. Mais une partie des
	 * fichiers que les utilisateurs importent sort d'un convertisseur PDF vers OFX, qui recopie la
	 * date telle qu'elle figure sur le relevé (JJ/MM/AAAA) et va jusqu'à écrire un libellé à la
	 * place (« SOLDE CREDITEUR AU 30/04/2026 » sur les lignes de solde).
	 *
	 * Rendre NULL plutôt que lever laisse l'appelant décider ligne par ligne, et ferme surtout un
	 * piège muet : new \DateTime('') rend la date du jour, donc une balise vide passait pour
	 * aujourd'hui sans que rien ne le signale.
	 */
	public static function parseDate(?string $value): ?string {

		if($value === NULL) {
			return NULL;
		}

		$value = trim($value);

		if(preg_match('/^(\d{8})/', $value, $matches)) {
			$date = \DateTime::createFromFormat('!Ymd', $matches[1]);
		} else if(preg_match('/^(\d{2}\/\d{2}\/\d{4})$/', $value, $matches)) {
			$date = \DateTime::createFromFormat('!d/m/Y', $matches[1]);
		} else {
			return NULL;
		}

		// createFromFormat ne refuse pas un quantième impossible, il le reporte : 20260231 devient
		// le 3 mars. Une date que le format a dû corriger n'est pas celle du fichier.
		$errors = \DateTime::getLastErrors();

		if($date === FALSE or ($errors !== FALSE and $errors['warning_count'] + $errors['error_count'] > 0)) {
			return NULL;
		}

		return $date->format('Y-m-d');

	}

	/**
	 * La période du relevé, ou [] si le fichier n'en porte aucune de lisible.
	 *
	 * DTSTART et DTEND décrivent l'étendue des opérations : quand ils sont illisibles, ces
	 * opérations la donnent tout aussi bien. Le repli vaut mieux qu'un refus, la période ne servant
	 * qu'à écarter ce qu'un import Enable Banking a déjà couvert (extractOperations).
	 */
	public static function extractImport(\DOMDocument $ofx, ?string $field = NULL): array {

		$dates = [];

		foreach($ofx->getElementsByTagName('dtposted') as $node) {

			$date = self::parseDate($node->nodeValue);

			if($date !== NULL) {
				$dates[] = $date;
			}

		}

		$startDate = self::parseDate($ofx->getElementsByTagName('dtstart')->item(0)?->nodeValue);
		$endDate = self::parseDate($ofx->getElementsByTagName('dtend')->item(0)?->nodeValue);

		if($startDate === NULL and $dates !== []) {
			$startDate = min($dates);
		}

		if($endDate === NULL and $dates !== []) {
			$endDate = max($dates);
		}

		if($startDate === NULL or $endDate === NULL) {
			\Fail::log('Import::ofxDate', wrapper: $field);
			return [];
		}

		return [
			'startDate' => $startDate,
			'endDate' => $endDate,
		];

	}

	public static function extractAccount(\DOMDocument $ofx, ?string $field = NULL): array {

		$bankIds = [];
		foreach($ofx->getElementsByTagName('bankid') as $bankId) {
			$bankIds[] = $bankId->nodeValue;
		}
		$bankIds = array_unique($bankIds);

		if(count($bankIds) > 1) {
			\Fail::log('Import::ofxSeveralBankId', wrapper: $field);
			return [];
		}

		$accountIds = [];
		foreach($ofx->getElementsByTagName('acctid') as $accountId) {
		  $parent = $accountId->parentNode;
		  // On ne garde que les comptes bancaire (BANKACCTFROM) par opposition aux compte cartes
		  if($parent?->nodeName !== 'bankacctfrom') {
		    continue;
		  }
		  $stmtBlock = $parent?->parentNode;
		  if($stmtBlock !== NULL and $stmtBlock->getElementsByTagName('stmttrn')->length > 0) {
		    $accountIds[] = $accountId->nodeValue;
		  }
		}

		$accountIds = array_unique($accountIds);

		if(count($accountIds) > 1) {
			\Fail::log('Import::ofxSeveralAccountId', wrapper: $field);
			return [];
		}

		if($ofx->getElementsByTagName('bankid')->item(0) !== NULL) {
			$bankId = $ofx->getElementsByTagName('bankid')->item(0)->nodeValue;
		} else {
			$bankId = NULL;
		}
		if($ofx->getElementsByTagName('acctid')->item(0) !== NULL) {
			$accountId = $ofx->getElementsByTagName('acctid')->item(0)->nodeValue;
		} else {
			$accountId = NULL;
		}

		return [$bankId, $accountId];

	}

	/**
	 * L'IBAN du compte du fichier. Un OFX n'a pas de balise pour lui : certaines banques l'écrivent dans ACCTID, les
	 * banques françaises y écrivent le numéro de compte du RIB, que BANKID et BRANCHID complètent, ou le RIB entier.
	 * Le RIB donne alors l'IBAN, sa clé se calculant sur la banque, le guichet et le compte (clé RIB, puis ISO 13616),
	 * et la clé que le fichier porte, dans ACCTKEY ou à la fin du RIB, doit tomber sur celle calculée. Ni le RIB ni
	 * l'OFX ne disent le pays : l'IBAN se calcule français, et le RIB de même forme d'un compte de Monaco en
	 * donnerait un faux. Rien d'autre ne désigne un IBAN.
	 */
	public static function extractIban(\DOMDocument $ofx): ?string {

		$accountNode = $ofx->getElementsByTagName('bankacctfrom')->item(0);

		if($accountNode === NULL) {
			return NULL;
		}

		$read = function(string $tag) use($accountNode): ?string {
			$node = $accountNode->getElementsByTagName($tag)->item(0);
			return ($node === NULL) ? NULL : mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $node->nodeValue));
		};

		$accountId = $read('acctid');

		if($accountId === NULL) {
			return NULL;
		}

		if(BankAccountLib::isIban($accountId)) {
			return $accountId;
		}

		if(preg_match('/^([0-9]{5})([0-9]{5})([0-9A-Z]{11})([0-9]{2})$/', $accountId, $rib) === 1) {
			[, $bankId, $branchId, $accountId, $keyRead] = $rib;
		} else {
			$bankId = $read('bankid');
			$branchId = $read('branchid');
			$keyRead = $read('acctkey');
		}

		if(
			preg_match('/^[0-9]{5}$/', $bankId ?? '') !== 1 or
			preg_match('/^[0-9]{5}$/', $branchId ?? '') !== 1 or
			preg_match('/^[0-9A-Z]{11}$/', $accountId) !== 1
		) {
			return NULL;
		}

		// Clé RIB : les lettres du compte valent un chiffre (A et J 1, B, K et S 2…), puis 97 moins le reste de
		// 89 × banque + 15 × guichet + 3 × compte, qui tient dans un entier
		$accountDigits = strtr($accountId, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', '12345678912345678923456789');
		$key = sprintf('%02d', 97 - ((89 * (int)$bankId + 15 * (int)$branchId + 3 * (int)$accountDigits) % 97));

		if($keyRead !== NULL and $keyRead !== $key) {
			return NULL;
		}

		$bban = $bankId.$branchId.$accountId.$key;

		// Les chiffres de contrôle de l'IBAN : 98 moins le reste, modulo 97, du BBAN suivi de FR00, les lettres
		// valant deux chiffres (A = 10)
		$remainder = 0;

		foreach(str_split($bban.'FR00') as $character) {

			$value = ctype_digit($character) ? $character : (string)(ord($character) - 55);

			foreach(str_split($value) as $digit) {
				$remainder = ($remainder * 10 + (int)$digit) % 97;
			}

		}

		return 'FR'.sprintf('%02d', 98 - $remainder).$bban;

	}

	/**
	 * Les mouvements du fichier, et les lignes qu'aucune date ne rattache à une journée.
	 *
	 * Une ligne sans date lisible n'est pas toujours une ligne perdue : les convertisseurs PDF vers
	 * OFX rendent les soldes du relevé sous la forme d'une transaction, montant compris. L'importer
	 * créerait un mouvement qui n'a jamais eu lieu. Elle est donc écartée, mais comptée, pour que
	 * l'écran de l'import dise ce qu'il n'a pas pris.
	 */
	public static function extractOperations(\DOMDocument $ofx, BankAccount $eBankAccount, Import $eImport): array {

		$cCashflow = new \Collection();
		$fitidUndated = [];

		$transactions = $ofx->getElementsByTagName('stmttrn');

		$periodsSynchronization = ImportLib::getSynchronizationCovered($eBankAccount);
		$periodsStatement = ImportLib::getStatementCovered($eBankAccount);
		$fitidCovered = [];

		$cThirdParty = \thirdParty\ThirdPartyLib::getAll(new \Search());

    $index = 0;
    foreach($transactions as $node) {

			$apiOrder = $index;
			$index++;

			$date = self::parseDate($node->getElementsByTagName('dtposted')->item(0)?->nodeValue);
			$fitid = $node->getElementsByTagName('fitid')->item(0)->nodeValue;

			if($date === NULL) {
				$fitidUndated[] = $fitid;
				continue;
			}

			// On ignore les écritures qui pourraient avoir déjà été importées par des imports via enable banking.
			// Les dépenses d'une carte à débit différé font exception : la synchronisation ne rapporte du
			// compte que leur prélèvement groupé, et ce fichier est la seule voie par laquelle leur détail entre.
			if(
				self::isCardTransaction($node) === FALSE and
				ImportLib::getCovering($date, $periodsSynchronization) !== NULL
			) {
				continue;
			}

			if(ImportLib::getCovering($date, $periodsStatement) !== NULL) {
				$fitidCovered[] = $fitid;
				continue;
			}

			$amount = floatval(str_replace(',', '.', $node->getElementsByTagName('trnamt')->item(0)->nodeValue));
			if(is_null($node->getElementsByTagName('name')->item(0))) {
				$name = '';
			} else {
				$name = $node->getElementsByTagName('name')->item(0)->nodeValue;
			}
			if(is_null($node->getElementsByTagName('memo')->item(0))) {
				$memo = $name;
			} else {
				$memo = $node->getElementsByTagName('memo')->item(0)->nodeValue;
			}
			$memo = ucfirst(strtolower($memo));
			if($name === '') {
				$name = $memo;
			}

			if($amount >= 0) {
				$type = Cashflow::CREDIT;
			} else {
				$type = Cashflow::DEBIT;
			}

			$cCashflow->append(new Cashflow([
				'date' => $date,
				// L'OFX n'expose que DTPOSTED : pas de distinction booking/value, bookingDate = date
				'bookingDate' => $date,
				'type' => strtolower($type),
				'amount' => $amount,
				'name' => $name,
				'memo' => $memo,
				'fitid' => $fitid,
				'account' => $eBankAccount,
				'import' => $eImport,
				'apiOrder' => $apiOrder,
				'suggestedThirdParty' => \thirdParty\ThirdPartyLib::getByCashflow($cThirdParty, new Cashflow(['name' => $name, 'memo' => $memo, 'type' => strtolower($type)])),
			]));
    }

		return [$cCashflow, $fitidUndated, $fitidCovered];

	}

	/** Une transaction du relevé d'une carte (CCSTMTRS), par opposition à celle du relevé du compte (STMTRS). */
	private static function isCardTransaction(\DOMNode $node): bool {

		for($parent = $node->parentNode; $parent !== NULL; $parent = $parent->parentNode) {
			if($parent->nodeName === 'ccstmtrs') {
				return TRUE;
			}
		}

		return FALSE;

	}
}
?>
