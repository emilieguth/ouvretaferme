<?php
namespace projection;

class ProjectionLineUi {

	/**
	 * Ce que contient la ligne, dit comme l'exploitant le dit, avec le numéro de compte quand il aide à
	 * comprendre (décidé le 2026-10-19). Les lignes rares n'en ont pas : leur nom suffit.
	 */
	public static function getDescription(string $line): ?string {

		return match($line) {
			ProjectionLine::SALES => s("Tout ce que vous facturez à vos clients (70)"),
			ProjectionLine::PRODUCTION_STORED => s("Ce que vous avez produit sans le vendre encore, ou pour vous-même (71, 72, 73)"),
			ProjectionLine::GRANTS => s("PAC, aides à l'installation, subventions de fonctionnement (74)"),
			ProjectionLine::FLAT_RATE_REFUND => s("Ce que le service des impôts vous reverse au titre du remboursement forfaitaire agricole"),
			ProjectionLine::PURCHASES => s("Semences, plants, aliments, engrais, carburant, petites fournitures (60)"),
			ProjectionLine::PURCHASES_STOCK_VARIATION => s("Ce que vos stocks d'achats ont pris ou perdu dans l'année (603)"),
			ProjectionLine::EXTERNAL_SERVICES => s("Location, entretien, assurances, comptable, banque, transport (61, 62)"),
			ProjectionLine::TAXES => s("Taxe foncière, CFE, taxes diverses (63)"),
			ProjectionLine::SALARIES => s("Les salaires et leurs cotisations (64)"),
			ProjectionLine::OPERATOR_REMUNERATION => s("Ce que vous vous versez, et vos cotisations MSA (644, 646)"),
			ProjectionLine::OTHER_INCOME => s("Redevances, jetons, produits divers (75)"),
			ProjectionLine::GRANT_SHARE_AND_REVERSALS => s("La part d'une subvention d'équipement comptée chaque année, et les provisions reprises (78, 79)"),
			ProjectionLine::DEDICATED_FUNDS_USE => s("La part des subventions déjà reçues que vous dépenserez dans l'année (789)"),
			ProjectionLine::OTHER_EXPENSES => s("Cotisations à des groupements, pénalités, charges diverses (65)"),
			ProjectionLine::DEPRECIATION => s("La part du prix du matériel que vous consommez dans l'année (681)"),
			ProjectionLine::DEDICATED_FUNDS_REPORT => s("Les subventions reçues pour un projet et pas encore dépensées en fin d'année (689)"),
			ProjectionLine::FINANCIAL_INCOME => s("Les intérêts de vos placements (76)"),
			ProjectionLine::EXCEPTIONAL_INCOME => s("Régularisations d'années passées, opérations inhabituelles (77)"),
			ProjectionLine::FINANCIAL_EXPENSES => s("Les intérêts de vos emprunts (66)"),
			ProjectionLine::EXCEPTIONAL_EXPENSES => s("Régularisations d'années passées, opérations inhabituelles (67)"),
			ProjectionLine::OPENING_BALANCE => s("Ce que vous avez en banque et en caisse au premier jour (51, 53, 54)"),
			ProjectionLine::OPERATOR_CONTRIBUTIONS => s("L'argent que vous versez de votre poche sur le compte de la structure (108, 455)"),
			ProjectionLine::INVESTMENT_GRANTS => s("Les subventions reçues pour un investissement, matériel ou bâtiment (13)"),
			ProjectionLine::OPERATOR_DRAWINGS => s("L'argent que vous prenez sur le compte de la structure pour vivre (108, 455)"),
			ProjectionLine::VAT_PREVIOUS => s("Ce que vous verserez à l'État pour la période close avant le début du prévisionnel, ou le crédit qu'il vous doit, en négatif"),
			ProjectionLine::LIVESTOCK_SOLD_VALUE,
			ProjectionLine::JOINT_PROFIT_SHARE,
			ProjectionLine::FINANCIAL_REVERSALS,
			ProjectionLine::EXCEPTIONAL_REVERSALS,
			ProjectionLine::JOINT_LOSS_SHARE,
			ProjectionLine::FINANCIAL_PROVISIONS,
			ProjectionLine::ASSETS_SOLD_VALUE,
			ProjectionLine::EXCEPTIONAL_PROVISIONS,
			ProjectionLine::EMPLOYEE_PROFIT_SHARING,
			ProjectionLine::INCOME_TAX => NULL,
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = ProjectionLine::model()->describer($property, [
			'line' => s("Ligne"),
			'amount' => s("Montant"),
			'variationPercent' => s("Évolution"),
			'source' => s("Source"),
			'vatRate' => s("Taux de TVA"),
			'comment' => s("Note"),
		]);

		switch($property) {

			case 'line' :
				$d->values = [
					ProjectionLine::SALES => s("Ventes"),
					ProjectionLine::PRODUCTION_STORED => s("Production stockée et immobilisée"),
					ProjectionLine::GRANTS => s("Aides et subventions"),
					ProjectionLine::FLAT_RATE_REFUND => s("Remboursement forfaitaire de TVA"),
					ProjectionLine::OTHER_INCOME => s("Autres produits de gestion"),
					ProjectionLine::GRANT_SHARE_AND_REVERSALS => s("Quote-part de subventions et reprises"),
					ProjectionLine::DEDICATED_FUNDS_USE => s("Utilisation des fonds dédiés"),
					ProjectionLine::JOINT_PROFIT_SHARE => s("Quote-part de résultat en commun reçue"),
					ProjectionLine::FINANCIAL_INCOME => s("Produits financiers"),
					ProjectionLine::FINANCIAL_REVERSALS => s("Reprises financières"),
					ProjectionLine::EXCEPTIONAL_INCOME => s("Produits exceptionnels"),
					ProjectionLine::EXCEPTIONAL_REVERSALS => s("Reprises exceptionnelles"),
					ProjectionLine::PURCHASES => s("Achats"),
					ProjectionLine::PURCHASES_STOCK_VARIATION => s("Variation des stocks d'achats"),
					ProjectionLine::EXTERNAL_SERVICES => s("Services extérieurs"),
					ProjectionLine::TAXES => s("Impôts et taxes"),
					ProjectionLine::SALARIES => s("Salaires et charges sociales"),
					ProjectionLine::OPERATOR_REMUNERATION => s("Rémunération et cotisations de l'exploitant"),
					ProjectionLine::OTHER_EXPENSES => s("Autres charges de gestion"),
					ProjectionLine::LIVESTOCK_SOLD_VALUE => s("Valeur comptable des immobilisations cédées"),
					ProjectionLine::DEPRECIATION => s("Dotations aux amortissements et provisions"),
					ProjectionLine::DEDICATED_FUNDS_REPORT => s("Report en fonds dédiés"),
					ProjectionLine::JOINT_LOSS_SHARE => s("Quote-part de résultat en commun versée"),
					ProjectionLine::FINANCIAL_EXPENSES => s("Charges financières"),
					ProjectionLine::FINANCIAL_PROVISIONS => s("Dotations financières"),
					ProjectionLine::EXCEPTIONAL_EXPENSES => s("Charges exceptionnelles"),
					ProjectionLine::ASSETS_SOLD_VALUE => s("Valeur comptable des actifs cédés"),
					ProjectionLine::EXCEPTIONAL_PROVISIONS => s("Dotations exceptionnelles"),
					ProjectionLine::EMPLOYEE_PROFIT_SHARING => s("Participation des salariés"),
					ProjectionLine::INCOME_TAX => s("Impôt sur les bénéfices"),
					ProjectionLine::OPENING_BALANCE => s("En banque au départ"),
					ProjectionLine::OPERATOR_CONTRIBUTIONS => s("Apports de l'exploitant"),
					ProjectionLine::INVESTMENT_GRANTS => s("Subventions d'investissement"),
					ProjectionLine::OPERATOR_DRAWINGS => s("Prélèvements de l'exploitant"),
					ProjectionLine::VAT_PREVIOUS => s("TVA d'avant la période"),
				];
				break;

		}

		return $d;

	}

}
?>
