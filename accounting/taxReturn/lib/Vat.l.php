<?php
namespace taxReturn;

/**
 * GA, la TVA collectée du bas de la 2139-B (R75 de l'incrément 3 de la liasse fiscale), depuis les
 * déclarations de TVA de Ouvretaferme qui couvrent l'exercice.
 *
 * Précisée deux fois le 26/09/2026 par le chef de produit (`specification-i3.md`, sous R75) :
 * - GA est la TVA collectée, pas la TVA brute due. La case s'intitule « Montant de la TVA collectée »
 *   (notice 2139), et ISACOMPTA la calcule sur le crédit des comptes 44571 à 44578, la TVA
 *   autoliquidée due, en 4452, étant hors de ce calcul ;
 * - on part donc de la TVA brute de chaque déclaration, dont on retire l'autoliquidation et la TVA
 *   antérieurement déduite à reverser, qui ne sont facturées à personne ;
 * - les cessions d'immobilisations et les livraisons à soi-même restent : c'est de la TVA facturée,
 *   ou due, que la structure reverse ;
 * - quand une déclaration mêle de la TVA autoliquidée aux lignes par taux sans ligne « dont » pour
 *   l'isoler, GA n'est pas pré-calculée : on ne retranche jamais une estimation (R70).
 *
 * Le calcul est pur (compute()), la lecture des déclarations est à part (getByFinancialYear()).
 */
class VatLib {

	/**
	 * Ce que chaque formulaire retire de sa TVA brute due, ligne par ligne, parce que ces lignes
	 * portent chacune une TVA autoliquidée ou reversée qui a sa propre case. La TVA brute part de
	 * GROSS_TAX_FIELDS du formulaire, pour suivre ce que chaque millésime y fait entrer.
	 *
	 * - CA3 (3310-CA3) : les importations des lignes I1 à I6, la ligne 15, TVA antérieurement
	 *   déduite à reverser, et la ligne 5B, sommes à ajouter (Y6) ;
	 * - CA12 (3517-S) : les lignes AA, AB et AC, achats d'énergie, achats auprès d'un assujetti non
	 *   établi en France (art. 283-1 du CGI) et prestations (art. 283-2), chacune avec sa taxe. Ses
	 *   sommes à ajouter, ligne AD, ne sont pas dans sa ligne 16 ;
	 * - CA12A (3517-AGR) : les importations, les lignes 9B et 9C, la ligne 13 des acquisitions
	 *   intracommunautaires, la ligne 14, TVA antérieurement déduite à reverser, et la ligne 4B, sommes
	 *   à ajouter (Y6).
	 */
	const EXCLUDED = [
		\vat\Declaration::CA3 => ['0210', '0211', '0212', '0213', '0214', '0215', '0600', '0602'],
		\vat\Declaration::CA12 => ['0030', '0040', '0044'],
		\vat\Declaration::CA12A => ['0210', '0211', '0212', '0213', '0214', '0215', '0030', '0044', '0031', '0600', '0602'],
	];

	/**
	 * Les sommes à ajouter de chaque formulaire, avec leur ligne (Y6, arbitrage du 29/09/2026) :
	 * régularisations, acompte congés ou TVA collectée oubliée, rien ne dit quelle part est collectée.
	 * Elles restent hors de GA, et une seule non nulle laisse GA à renseigner.
	 */
	const ADDED_SUMS = [
		\vat\Declaration::CA3 => ['0602' => '5B'],
		\vat\Declaration::CA12 => ['0602' => 'AD'],
		\vat\Declaration::CA12A => ['0602' => '4B'],
	];

	/**
	 * Les lignes « dont » d'une TVA autoliquidée que les lignes par taux comptent déjà, et qui s'en
	 * retirent : sur la CA3, la ligne 17, taxe des acquisitions intracommunautaires de la ligne B2.
	 */
	const INCLUDED = [
		\vat\Declaration::CA3 => ['0035'],
		\vat\Declaration::CA12 => [],
		\vat\Declaration::CA12A => [],
	];

	/**
	 * Les bases d'une autoliquidation dont la taxe va aux lignes par taux sans ligne « dont » qui
	 * l'isole : une seule non nulle, et la TVA collectée de la déclaration ne se sépare plus de ce
	 * qu'elle ne doit pas compter. Relevé sur la notice 3310-CA3 2026 : A3, prestations d'un assujetti
	 * non établi en France (art. 283-2) ; A5, sorties de régime fiscal suspensif ; B3, achats
	 * d'électricité et de gaz ; B4, achats auprès d'un assujetti non établi en France (art. 283-1).
	 * Les deux autres formulaires donnent à chaque autoliquidation sa ligne de taxe, retirée par
	 * EXCLUDED ; le 3517-S n'a que ses acquisitions intracommunautaires de biens pour rejoindre les
	 * lignes par taux, repérées dans les écritures (INTRACOM_GOODS).
	 */
	const UNSEPARABLE = [
		\vat\Declaration::CA3 => ['0044' => 'A3', '0051' => 'A5', '0030' => 'B3', '0040' => 'B4'],
		\vat\Declaration::CA12 => [],
		\vat\Declaration::CA12A => [],
	];

	/**
	 * La ligne A2 de la CA3, autres opérations imposables. Ouvretaferme y met les cessions
	 * d'immobilisations, qui restent dans GA. Quand elle ne vaut plus ce que la comptabilité y mettait,
	 * c'est qu'on y a ajouté d'autres opérations, dont peut-être des achats autoliquidés : sa taxe ne se
	 * sépare plus.
	 */
	const OTHER_TAXABLE = '0981';
	const OTHER_TAXABLE_LINE = 'A2';

	/**
	 * Les acquisitions intracommunautaires de biens d'une CA12 : le 3517-S n'a pas de ligne pour elles,
	 * elles rejoignent donc les lignes par taux, base et taxe (Ca12_2024Lib::collect()).
	 */
	const INTRACOM_GOODS = 'intracomGoods';

	/**
	 * Ce qui empêche GA d'être pré-calculée, par nature.
	 */
	const UNCOVERED = 'uncovered';
	const OVERFLOW = 'overflow';
	// Deux déclarations qui couvrent les mêmes jours compteraient leur TVA deux fois, un brouillon resté à côté de la
	// déclaration déposée comme une CA3 de décembre à côté de la CA12 de l'année (audit du 14/10/2026, C9)
	const OVERLAP = 'overlap';
	const BASE = 'base';
	const ADDED = 'added';

	/**
	 * Les déclarations de TVA dont la période touche l'exercice, avec ce que compute() doit savoir de
	 * chacune. Un brouillon compte : la CA12 annuelle se dépose souvent en même temps que la liasse, et
	 * c'est la déclaration de Ouvretaferme telle qu'elle a été enregistrée.
	 *
	 * @param bool $hasVat L'assujettissement au début de l'exercice
	 */
	public static function getByFinancialYear(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $hasVat): array {

		$cDeclaration = \vat\Declaration::model()
			->select(['id', 'from', 'to', 'status', 'cerfa', 'cerfaYear', 'data', 'collectedData'])
			->where('m1.from', '<=', $eFinancialYear['endDate'])
			->where('m1.to', '>=', $eFinancialYear['startDate'])
			->sort(['from' => SORT_ASC])
			->getCollection();

		$declarations = [];

		foreach($cDeclaration as $eDeclaration) {

			$declarations[] = [
				'id' => $eDeclaration['id'],
				'from' => $eDeclaration['from'],
				'to' => $eDeclaration['to'],
				'status' => $eDeclaration['status'],
				'cerfa' => $eDeclaration['cerfa'],
				'year' => $eDeclaration['cerfaYear'] ?? \vat\CerfaLib::getYearForPeriod($eDeclaration['from']),
				'data' => $eDeclaration['data'] ?? [],
				'collectedData' => $eDeclaration['collectedData'],
				'hasIntracomGoods' => \vat\VatLib::hasIntracomGoodsIncompatibility(
					$eStructure,
					$eFinancialYear,
					$eDeclaration['cerfa'],
					\vat\VatLib::getSearchForPeriod($eDeclaration['from'], $eDeclaration['to'])
				),
			];

		}

		return self::compute($declarations, $eFinancialYear['startDate'], $eFinancialYear['endDate'], $hasVat);

	}

	/**
	 * GA et ce qui la compose : `value` (NULL si elle est à renseigner), `declarations` (la TVA
	 * collectée de chacune, `amount`), `missing` (ce qui l'empêche d'être pré-calculée).
	 *
	 * Une structure non assujettie au début de l'exercice et sans aucune déclaration n'a rien collecté :
	 * GA vaut 0, renseignée. Assujettie, ou dès qu'une déclaration existe, les déclarations doivent
	 * couvrir tout l'exercice, jour pour jour, sans en déborder : une déclaration à cheval sur deux
	 * exercices ne dit pas quelle part de sa TVA revient à celui-ci.
	 *
	 * @param array $declarations Triées par début de période : `from`, `to`, `status`, `cerfa`, `year`, `data`, `collectedData`, `hasIntracomGoods`
	 */
	public static function compute(array $declarations, string $startDate, string $endDate, bool $hasVat): array {

		$result = [
			'value' => NULL,
			'declarations' => [],
			'missing' => [],
		];

		if($declarations === [] and $hasVat === FALSE) {
			$result['value'] = 0;
			return $result;
		}

		$cursor = $startDate;
		$declarationLast = NULL;

		foreach($declarations as $declaration) {

			if($declaration['from'] < $startDate or $declaration['to'] > $endDate) {
				$result['missing'][] = ['type' => self::OVERFLOW, 'declaration' => $declaration];
			}

			if($declaration['from'] > $cursor) {
				$result['missing'][] = ['type' => self::UNCOVERED, 'from' => $cursor, 'to' => self::shift($declaration['from'], -1)];
			}

			if(
				$declarationLast !== NULL and
				$declaration['from'] < $cursor
			) {
				$result['missing'][] = ['type' => self::OVERLAP, 'declaration' => $declaration, 'previous' => $declarationLast];
			}

			if(
				$declarationLast === NULL or
				$declaration['to'] > $declarationLast['to']
			) {
				$declarationLast = $declaration;
			}

			$cursor = max($cursor, self::shift($declaration['to'], 1));

			foreach(self::getUnseparable($declaration) as $line => $amount) {
				$result['missing'][] = ['type' => self::BASE, 'declaration' => $declaration, 'line' => $line, 'amount' => $amount];
			}

			foreach(self::ADDED_SUMS[$declaration['cerfa']] as $field => $line) {

				$amount = self::sum($declaration['data'], [$field]);

				if($amount !== 0.0) {
					$result['missing'][] = ['type' => self::ADDED, 'declaration' => $declaration, 'line' => $line, 'amount' => $amount];
				}

			}

			$result['declarations'][] = $declaration + ['amount' => self::getCollected($declaration)];

		}

		if($cursor <= $endDate) {
			$result['missing'][] = ['type' => self::UNCOVERED, 'from' => $cursor, 'to' => $endDate];
		}

		if($result['missing'] === []) {
			$result['value'] = (int)round(array_sum(array_column($result['declarations'], 'amount')));
		}

		return $result;

	}

	/**
	 * La TVA collectée d'une déclaration : sa TVA brute, moins ce qu'elle compte d'autoliquidé ou de
	 * reversé. Les montants enregistrés sont ceux de l'écran de TVA, saisies comprises.
	 */
	public static function getCollected(array $declaration): float {

		$cerfa = $declaration['cerfa'];
		$class = \vat\CerfaLib::resolve($cerfa, $declaration['year']);

		$fields = array_diff($class::GROSS_TAX_FIELDS, self::EXCLUDED[$cerfa]);

		return round(self::sum($declaration['data'], $fields) - self::sum($declaration['data'], self::INCLUDED[$cerfa]), 2);

	}

	/**
	 * Les lignes d'une déclaration qui mêlent aux lignes par taux une TVA autoliquidée qu'on ne peut
	 * pas en retirer, avec leur base.
	 */
	public static function getUnseparable(array $declaration): array {

		$cerfa = $declaration['cerfa'];
		$data = $declaration['data'];

		$lines = [];

		foreach(self::UNSEPARABLE[$cerfa] as $field => $line) {

			$amount = self::sum($data, [$field]);

			if($amount !== 0.0) {
				$lines[$line] = $amount;
			}

		}

		// Une déclaration enregistrée avant que collectedData n'existe ne dit pas ce que la comptabilité
		// mettait en A2 : sa ligne A2 est tenue pour celle que Ouvretaferme a pré-remplie
		if(
			$cerfa === \vat\Declaration::CA3 and
			$declaration['collectedData'] !== NULL and
			round(self::sum($data, [self::OTHER_TAXABLE]) - self::sum($declaration['collectedData'], [self::OTHER_TAXABLE]), 2) !== 0.0
		) {
			$lines[self::OTHER_TAXABLE_LINE] = self::sum($data, [self::OTHER_TAXABLE]);
		}

		if($declaration['hasIntracomGoods']) {
			$lines[self::INTRACOM_GOODS] = NULL;
		}

		return $lines;

	}

	/**
	 * Une case enregistrée vaut un nombre ou une chaîne numérique ; une case jamais servie vaut 0
	 * (CerfaLib::get()).
	 */
	private static function sum(array $data, array $fields): float {

		$total = 0.0;

		foreach($fields as $field) {

			$value = $data[$field] ?? 0;

			if(is_numeric($value)) {
				$total += (float)$value;
			}

		}

		return round($total, 2);

	}

	private static function shift(string $date, int $days): string {
		return date('Y-m-d', strtotime($date.' '.sprintf('%+d', $days).' day'));
	}

}
?>
