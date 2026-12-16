<?php
namespace financialYear;

Class ArchiveDocumentUi {


	public function getCsvHeader(string $type, array $options = []): array {

		return match($type) {

			ArchiveSetting::ACCOUNTING_PLAN => [
				s("Numéro de compte"),
				s("Libellé"),
				s("Visible ?"),
				s("Personnalisé ?"),
				s("Code journal ?"),
				s("Numéro de compte de TVA"),
				s("Taux de TVA"),
			],

			ArchiveSetting::VAT_TABLE => [
				s("Taux"),
			],

			DocumentLib::INCOME_BOOK => [
				s("Catégorie de revenu"),
				s("Date"),
				s("Pièce"),
				s("Libellé"),
				s("Client"),
				s("Règlement"),
				s("Montant HT"),
			],

			DocumentLib::PURCHASE_BOOK => [
				s("Date"),
				s("Pièce"),
				s("Libellé"),
				s("Fournisseur"),
				s("Règlement"),
				s("Montant HT"),
			],

			ArchiveSetting::JOURNAL => [
				s("Date"),
				s("Journal"),
				s("Numéro d'écriture"),
				s("Numéro de compte"),
				s("Libellé du compte"),
				s("Pièce comptable"),
				s("Libellé"),
				s("Tiers"),
				s("Débit"),
				s("Crédit"),
			],

			ArchiveSetting::BALANCE => [
				s("Compte"),
				s("Libellé"),
				s("Cumul (D)"),
				s("Cumul (C)"),
				s("Solde (D)"),
				s("Solde (C)"),
			],

			ArchiveSetting::ASSETS => [
				s("Compte"),
				s("Description"),
				s("Date d'acquisition"),
				s("Date de mise en service"),
				s("Mode E/F"),
				s("Durée (en mois)"),
				s("Valeur début"),
				s("Amortissements éco début exercice"),
				s("Dotation éco exercice"),
				s("Amortissements éco cumulés"),
				s("Dimin. de val. brut."),
				s("VNC Fin"),
				s("Amortissements dérogatoires début exercice"),
				s("Dotation dérogatoire exercice"),
				s("Reprise dérogatoire exercice"),
				s("Amortissements dérogatoires cumulés"),
				s("VNF fin"),
			],

			ArchiveSetting::BALANCE_SHEET => $options['hasPost'] ? [
				s("Poste actif"),
				s("Compte actif"),
				s("Libellé actif"),
				s("Brut"),
				s("Amort. prov."),
				s("Net"),
				s("Poste passif"),
				s("Compte passif"),
				s("Libellé passif"),
				s("Brut"),
				s("Amort. prov."),
				s("Net"),
			] : [
				s("Compte actif"),
				s("Libellé actif"),
				s("Brut"),
				s("Amort. prov."),
				s("Net"),
				s("Compte passif"),
				s("Libellé passif"),
				s("Brut"),
				s("Amort. prov."),
				s("Net"),
			],

			ArchiveSetting::SIG => [
				'',
				s("Montant"),
				s("Répartition (%)"),
			],

			ArchiveSetting::INCOME_STATEMENT => [
				s("Compte"),
				s("Charges"),
				s("Exercice {value}", FinancialYearUi::getYear($options['financialYear'])),
				s("Compte"),
				s("Produits"),
				s("Exercice {value}", FinancialYearUi::getYear($options['financialYear'])),
			],
		};

	}

	public function getTypeName(string $type): string {

		return match(Document::getKind($type)) {
			DocumentLib::INCOME_BOOK => s("Livre-journal des recettes {value}", Document::getYear($type)),
			DocumentLib::PURCHASE_BOOK => s("Registre des achats {value}", Document::getYear($type)),
			ArchiveSetting::ACCOUNTING_PLAN => s("Plan Comptable"),
			ArchiveSetting::FEC => s("FEC"),
			ArchiveSetting::JOURNAL => s("Livre journal"),
			ArchiveSetting::VAT_TABLE => s("Table de TVA"),
			ArchiveSetting::BALANCE => s("Balance"),
			ArchiveSetting::ASSETS => s("Immobilisations"),
			ArchiveSetting::BALANCE_SHEET => s("Bilan provisoire"),
			ArchiveSetting::OPENING => s("Bilan d'ouverture"),
			ArchiveSetting::CLOSING => s("Bilan de clôture"),
			ArchiveSetting::SIG => s("Soldes intermédiaires de gestion"),
			ArchiveSetting::INCOME_STATEMENT => s("Compte de résultat"),
		};

	}

}
