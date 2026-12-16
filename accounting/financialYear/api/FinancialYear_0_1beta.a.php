<?php
namespace financialYear;

/**
 * Pas de suppression : FinancialYearLib::delete() emporte avec l'exercice ses imports, ses PDF, ses
 * documents, ses amortissements, ses dépréciations, ses reports à nouveau, ses déclarations de TVA
 * et tout son plan comptable, sans vérifier qu'il soit vide. Une comptabilité entière ne se détruit
 * pas sur un appel HTTP.
 */
class FinancialYear_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'entries';

	public function __construct() {

		$this->list('financialYearList');
		$this->read('financialYear/{id}');

		$this->create('financialYear', function(\ApiData $data, array $properties) {

			$cFinancialYearOpen = FinancialYearLib::getOpenFinancialYears();

			if($cFinancialYearOpen->count() >= FinancialYearSetting::MAX_FINANCIAL_YEAR_OPEN) {
				throw new \ApiException('Cannot create a new financial year as there are already '.$cFinancialYearOpen->count().' financial years open', 'max_financial_year_open', 412);
			}

			$data->e->build($properties, $data->body, new \PropertyList('create', 'api'));

		});

		$this->update('financialYear/{id}', function(\ApiData $data, array $properties) {

			$data->e['nOperation'] = \journal\OperationLib::countByFinancialYear($data->e);
			$data->e['eOld'] = clone $data->e;

			$data->e->build($properties, $data->body, new \PropertyList('update', 'api'));

		});

		/**
		 * Le fichier des écritures comptables de l'exercice, celui qu'un cabinet ou l'administration
		 * demandent. Le contenu est rendu tel quel plutôt qu'une adresse de téléchargement : celle du
		 * produit (financialYear/fec:download) attend une session web, qu'un appelant porteur d'un jeton
		 * n'a pas. Compter environ 200 octets par écriture — 620 Ko pour les 3 172 lignes de l'exercice
		 * le plus fourni de la base de développement.
		 *
		 * Un exercice au livre des recettes n'en a pas : le FEC décrit des écritures en partie double,
		 * que ce régime ne tient pas. L'écran répond alors 404, l'API le dit.
		 *
		 * La génération est tracée comme celle du produit (LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION) :
		 * sortir la comptabilité d'un exercice laisse une trace, quel que soit le chemin emprunté.
		 */
		$this->requestGet('financialYear/{id}/fec', [], function(\ApiData $data) {

			if($data->e->isCashReceipts()) {
				throw new \ApiException('A cash receipts financial year has no FEC', 'no_fec', 412);
			}

			$operations = FecLib::generate($data->e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_FEC_GENERATION, $data->e);

			$data->push('filename', FecLib::getFilename(FinancialYearLib::getIdentity($data->eStructure, $data->e), $data->e).'.txt');

			// L'en-tête compte pour une ligne dans le fichier, pas dans les écritures rendues
			$data->push('lines', count($operations) - 1);
			$data->push('content', FecLib::formatFecData($operations));

		});

		/**
		 * Le grand livre : les écritures de l'exercice rangées sous leur compte, avec le solde qui court
		 * d'une ligne à la suivante et le total de chaque compte. C'est l'écran /journal/grand-livre, et
		 * le regroupement est celui qu'il emploie (OperationLib::groupForBook) : deux calculs séparés se
		 * seraient séparés davantage à la première correction.
		 *
		 * Le compte est un filtre facultatif, comme sur l'écran. Sans lui la réponse porte l'exercice
		 * entier : compter environ 250 octets par écriture, soit 5 Mo pour les 20 350 lignes de
		 * l'exercice le plus fourni de la base de développement. C'est le même choix que le FEC, et pour
		 * la même raison : un document comptable se lit d'un bloc ou ne se lit pas.
		 *
		 * Un exercice au livre des recettes n'en a pas : sans partie double, il n'y a ni compte à
		 * regrouper ni contrepartie à solder. L'écran répond alors 404, l'API le dit.
		 */
		$this->requestGet('financialYear/{id}/book', [
			'?accountLabel' => new \FilterValidator(['text8', 'min' => 1, 'max' => \journal\TrialBalanceLib::getPrecisionDetailed()]),
			'?thirdParty' => \journal\Operation::getValidator('thirdParty')
		], function(\ApiData $data) {

			self::assertDoubleEntry($data->e, 'book');

			// Une clé posée à NULL n'est pas une clé absente pour applySearch(), qui teste la présence
			// avant la valeur : seuls les filtres reçus entrent dans la recherche.
			$search = new \Search(['financialYear' => $data->e]);

			if($data->exists('accountLabel')) {
				$search->set('accountLabel', $data->get('accountLabel'));
			}

			if($data->exists('thirdParty')) {
				$search->set('thirdParty', $data->get('thirdParty'));
			}

			$book = \journal\OperationLib::groupForBook(\journal\OperationLib::getAllForBook($search));

			$data->push('accounts', $book['accounts']);
			$data->push('debit', $book['debit']);
			$data->push('credit', $book['credit']);
			$data->push('balance', $book['balance']);

		});

		/**
		 * La balance : un compte par ligne, son débit, son crédit et son solde sur la période. Elle
		 * agrège là où le grand livre déroule, et tient donc en quelques centaines de lignes quel que
		 * soit le nombre d'écritures.
		 *
		 * `precision` est le nombre de caractères sur lequel les comptes sont regroupés, de 3 à 10 comme sur
		 * l'écran : 3 rend la balance par classe, 10 la balance détaillée, où le numéro propre d'un tiers
		 * tient entier ; 9 y est ramené, comme sur l'écran. Un `accountLabel` plus précis
		 * que la précision demandée l'emporte, TrialBalanceLib::getPrecision() ne pouvant pas regrouper
		 * plus grossièrement que le filtre.
		 *
		 * Les dates débordant de l'exercice sont ramenées à ses bornes plutôt que refusées : la balance
		 * est celle d'un exercice, une période plus large n'aurait pas de sens et une erreur obligerait
		 * l'appelant à connaître les bornes avant d'appeler.
		 */
		$this->requestGet('financialYear/{id}/balance', [
			'?dateFrom' => new \FilterValidator('date'),
			'?dateTo' => new \FilterValidator('date'),
			'?precision' => new \FilterValidator(['int8', 'min' => 3, 'max' => \journal\TrialBalanceLib::getPrecisionDetailed()]),
			'?accountLabel' => new \FilterValidator(['text8', 'min' => 1, 'max' => \journal\TrialBalanceLib::getPrecisionDetailed()])
		], function(\ApiData $data) {

			self::assertDoubleEntry($data->e, 'balance');

			$search = new \Search();

			foreach(['dateFrom' => 'startDate', 'dateTo' => 'endDate', 'precision' => 'precision', 'accountLabel' => 'accountLabel'] as $argument => $property) {

				if($data->exists($argument)) {
					$search->set($property, $data->get($argument));
				}

			}

			$lines = [];
			$debit = 0.0;
			$credit = 0.0;

			foreach(\journal\TrialBalanceLib::extractByAccounts($search, $data->e) as $number => $line) {

				$lines[] = [
					'number' => $number,
					'account' => $line['account'],
					'accountDetail' => $line['accountDetail'] === '' ? NULL : $line['accountDetail'],
					// extractByAccounts nomme 'accountLabel' ce qui est la description du compte
					'label' => $line['accountLabel'],
					'debit' => $line['debit'],
					'credit' => $line['credit'],
					'balance' => round($line['debit'] - $line['credit'], 2)
				];

				$debit = round($debit + $line['debit'], 2);
				$credit = round($credit + $line['credit'], 2);

			}

			$data->push('precision', \journal\TrialBalanceLib::getPrecision($search));
			$data->push('lines', $lines);
			$data->push('debit', $debit);
			$data->push('credit', $credit);

		});

		/**
		 * Un état financier déjà généré, celui dont `documents` donne l'adresse. Le PDF passe par l'API
		 * plutôt que par media.ouvretaferme.org, qui le servirait sans jeton à quiconque tient l'adresse :
		 * un bilan ne se lit qu'avec les droits de la structure.
		 *
		 * L'écran ne sert le fichier enregistré que d'un exercice clos, et régénère le document de tout
		 * autre exercice à chaque téléchargement : sur un exercice ouvert ou rouvert, le fichier ne dit
		 * plus ce que l'écran montrerait. Les refus de l'écran valent ici (DocumentLib::acceptType() et
		 * hasContent()).
		 */
		// Un type que le produit ne connaît pas se refuse en 400, avant de chercher un document qu'il n'aurait jamais généré
		$this->requestGet('financialYear/{id}/document', [
			'type' => new \FilterValidator(['enum', DocumentLib::getTypes()])
		], function(\ApiData $data) {

			$type = $data->get('type');
			$eDocument = DocumentLib::getDocument($data->e, $type);

			if(
				$data->e->isClosed() === FALSE or
				DocumentLib::acceptType($data->e, $type) === FALSE or
				DocumentLib::hasContent($data->e, $type) === FALSE or
				$eDocument->empty() or
				$eDocument['generation'] !== Document::SUCCESS or
				$eDocument['content']->empty()
			) {
				throw new \ApiException('This document has not been generated', 'no_document', 412);
			}

			$content = \overview\PdfLib::getContentByPdf($eDocument['content']);

			if($content === NULL) {
				throw new \ApiException('This document has not been generated', 'no_document', 412);
			}

			$data->pushPdf($content, new PdfUi()->getFilename($data->e, $type));

		});

		$this->element(
			'financialYear\FinancialYear',
			fn() => [
				'id', 'startDate', 'endDate', 'status', 'plan',
				'taxSystem', 'incomeTax', 'legalCategory', 'gaecFormat', 'associates',
				'accountingType', 'accountingMode',
				'openDate', 'closeDate', 'hasOpeningBalance', 'allocationDate',
				'documents'
			],
			[
				'documents' => fn(\ApiData $data, FinancialYear $e) => self::getDocumentUrls($e)
			]
		);

	}

	/**
	 * Le grand livre et la balance décrivent des comptes qui se répondent : le livre des recettes n'en
	 * tient pas, et l'écran ferme les deux écrans à ce régime.
	 */
	private static function assertDoubleEntry(FinancialYear $eFinancialYear, string $document): void {

		if($eFinancialYear->isCashReceipts()) {
			throw new \ApiException('A cash receipts financial year has no '.$document, 'no_'.$document, 412);
		}

	}

	/**
	 * États financiers déjà générés, indexés par type (DocumentLib::getTypes()), chacun sous l'adresse
	 * de la route financialYear/{id}/document qui le rend. Un document en cours de génération ou en
	 * échec n'a pas de contenu : il est simplement absent, comme tout document d'un exercice qui
	 * n'est pas clos, ou que l'exercice ne propose pas.
	 *
	 * DocumentLib::hasContent() n'est pas rejoué : il lit la comptabilité, et cette liste se calcule
	 * pour chaque exercice rendu. La route du document le rejoue, et refuse alors en 412.
	 */
	private static function getDocumentUrls(FinancialYear $eFinancialYear): array {

		$urls = [];

		if($eFinancialYear->isClosed() === FALSE) {
			return $urls;
		}

		foreach($eFinancialYear['cDocument'] ?? [] as $type => $eDocument) {

			if(
				DocumentLib::acceptType($eFinancialYear, $type) === FALSE or
				$eDocument['generation'] !== Document::SUCCESS or
				$eDocument['content']->empty()
			) {
				continue;
			}

			$urls[$type] = \Lime::getProtocol().'://api.'.\Lime::getDomain().'/'.\ApiRoute::getVersion().'/financialYear/'.$eFinancialYear['id'].'/document?type='.urlencode($type);

		}

		return $urls;

	}


	public function getNewModel(\ApiData $data): FinancialYearModel {

		return new FinancialYearModel();

	}

	public function getNewElement(\ApiData $data): FinancialYear {

		return FinancialYearLib::getNewElementForCreate();

	}

}
?>
