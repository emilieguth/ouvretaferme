<?php
namespace asset;

class AssetSetting extends \Settings {

	const AMORTIZATION_DURATION_TOLERANCE = 0.2; // +/- 20% d'écart toléré

	// Les lignes de charge que propose l'autocomplétion du panneau « Imputer un frais », les plus récentes d'abord
	const EXPENSE_OPERATIONS_MAX = 20;

	/**
	 * Durée d'amortissement maximale, en mois. Cinquante ans : c'est le plafond du barème embarqué
	 * (company\AmortizationDuration va de 3 à 50 ans).
	 */
	const AMORTIZATION_DURATION_MAX = 600;

	// Les classes du PCG en clair : AccountSetting::IN_CONSTRUCTION_ASSETS_CLASS porte aussi 213, sous un autre libellé.
	const SALE_WITHOUT_DEFAULT_VAT_CLASSES = ['211', '212', '213', '214'];

	// Les motifs qu'une immobilisation financière n'a pas : des titres ne s'apportent pas par le panneau Céder, qui
	// n'écrit un apport que contre les titres reçus, et ne se détruisent ni ne se volent.
	const FINANCIAL_DISPOSAL_REASONS_EXCLUDED = [Asset::CONTRIBUTION, Asset::LOSS];

	// La période de régularisation d'un immeuble, en années civiles (article 207 de l'annexe II au CGI, II-3).
	const VAT_REVERSAL_YEARS_BUILDING = 20;

	/**
	 * Le premier jour où l'option pour les débits ne rend plus la cession d'un bien exigible à la livraison.
	 * Le CIBS, en vigueur le 1er janvier 2027 dans la rédaction de l'ordonnance n° 2026-671, taxe le secteur
	 * agricole à l'encaissement et n'ouvre les débits qu'au fournisseur d'une prestation de services
	 * (article L. 255-8 du CIBS, troisième alinéa) : la cession d'un incorporel les garde, pas celle d'un bien
	 * corporel. La borne se compare à la date de cession, jamais au jour où on la lit.
	 */
	const SALE_DEBITS_OPTION_CLOSED_FROM = '2027-01-01';

	/**
	 * Le premier jour où la revente d'un bien meuble sans TVA déduite à l'achat n'est plus exonérée d'office.
	 * Jusqu'au 31 décembre 2026, le bien qui n'a ouvert aucun droit à déduction se revend exonéré, quelle que
	 * soit la cause (article 261 du CGI, 3, 1°, a). Le CIBS, en vigueur le 1er janvier 2027, n'exonère plus que
	 * le bien utilisé exclusivement pour des opérations exonérées (article L213-79 du CIBS) et celui dont la TVA
	 * d'achat a été payée puis intégralement exclue du droit à déduction (article L213-80 du CIBS), le véhicule
	 * de tourisme surtout (article L221-36 du CIBS). Un achat sans TVA n'est ni l'un ni l'autre. La borne se
	 * compare à la date de cession, jamais au jour où on la lit.
	 */
	const SALE_UNDEDUCTED_EXEMPTION_CLOSED_FROM = '2027-01-01';

	/**
	 * Le premier jour du micro-BA : l'article 64 bis du CGI entre en vigueur le 1er janvier 2016 et compte ses
	 * recettes par année civile. Les années d'avant sont celles du forfait, dont le cumul d'amortissements se
	 * demande (`Asset::fiscalAmortizationBefore.before2016`).
	 */
	const REPUTED_MICRO_FROM = '2016-01-01';

}
?>
