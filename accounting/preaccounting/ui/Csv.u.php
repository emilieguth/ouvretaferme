<?php
namespace preaccounting;

class CsvUi {

	/** Les colonnes de l'export précomptable, au format FEC, présentées par une leçon de l'aide (`{{colonnes:…}}`). */
	public static function getExportFecDataList(): array {

		$list = [
			[
				s("Code journal"),
				'JournalCode',
				s("Code sur 2 à 4 caractères du journal"),
				'VEN'
			],
			[
				s("Libellé du journal"),
				'JournalLib',
				s("Nom du journal"),
				s("Ventes")
			],
			[
				s("Numéro de l'écriture"),
				'EcritureNum',
				s("Numéro de l'écriture comptable. Il doit être séquentiel et renseigné par le logiciel comptable, et ne pas comporter de \"trou\" au niveau de la numérotation."),
				123
			],
			[
				s("Date de l'écriture"),
				'EcritureDate',
				s("Date de l'écriture comptable. Par défaut c'est la date de livraison enregistrée de la vente, au format <pre>AAAAMMJJ</pre>."),
				\Clock::format('Ymd')
			],
			[
				s("Numéro de compte"),
				'CompteNum',
				s("Numéro de compte correspondant à la ligne sur 8 caractères."),
				'70120000'
			],
			[
				s("Libellé du compte"),
				'CompteLib',
				s("Le nom au sens du Plan Comptable du compte"),
				s("Vente de produits végétaux")
			],
		];
		if(FEATURE_ACCOUNTING_ACCRUAL) {
			$list = array_merge($list, [[
				s("Numéro de compte auxiliaire"),
				'CompAuxNum',
				s("Numéro du compte du tiers concerné par cette vente."),
				'41100001'
			],
				[
					s("Libellé de compte auxiliaire"),
					'CompAuxLib',
					s("Le nom du compte auxiliaire"),
					'Client XYZ'
				],
			]);
		} else {
			$list = array_merge($list, [[
				s("Numéro de compte auxiliaire"),
				'CompAuxNum',
				s("Ne sera jamais renseigné."),
				NULL
			],
				[
					s("Libellé de compte auxiliaire"),
					'CompAuxLib',
					s("Ne sera jamais renseigné."),
					NULL
				],
			]);
		}
		$list = array_merge($list, [[
				s("Référence de pièce justificative"),
				'PieceRef',
				s("Généralement le numéro de facture lié à la ligne de vente"),
				s("FA-123")
			],
			[
				s("Date de la pièce justificative"),
				'PieceDate',
				s("Soit la date de facture si elle existe, sinon la date de livraison de la vente."),
				\Clock::format('Ymd')
			],
			[
				s("Libellé de l'écriture"),
				'EcritureLib',
				s("Libellé de l'écriture comptable"),
				s("Facture {value}", 'FA-123')
			],
			[
				s("Montant au débit"),
				'Debit',
				s("Le montant renseigné pour une vente"),
				'10,50'
			],
			[
				s("Montant au crédit (utilisé dans les avoirs)"),
				'Credit',
				s("Le montant renseigné pour un avoir"),
				'10,50'
			],
			[
				s("Numéro de lettrage"),
				'EcritureLet',
				s("Ne sera jamais renseigné"),
				NULL
			],
			[
				s("Date du lettrage"),
				'DateLet',
				s("Ne sera jamais renseignée"),
				NULL
			],
			[
				s("Date de validation de l'écriture"),
				'ValidDate',
				s("Les écritures de l'export précomptable ne sont pas validées : la date de l'écriture est reprise ici."),
				\Clock::format('Ymd')
			],
			[
				s("Montant de la vente en devise (€)"),
				'Montantdevise',
				s("Montant de la vente ou de l'avoir, peut être positif ou négatif."),
				'-5,90'
			],
			[
				s("Devise (€)"),
				'Idevise',
				s("Sera toujours égal à EUR."),
				'EUR'
			],
			[
				s("Date de règlement"),
				'DateRglt',
				s("La date de l'opération bancaire rapprochée avec le règlement. À défaut de rapprochement, la date à laquelle le règlement a été enregistré. La colonne reste vide si la vente n'a aucun règlement."),
				\Clock::format('Ymd')
			],
			[
				s("Mode de règlement"),
				'ModeRglt',
				s("Le mode de règlement enregistré pour la vente"),
				s('Espèces')
			],
			[
				s("Nature de l'opération"),
				'NatOp',
				s("Ne sera jamais renseignée"),
				NULL
			],
		]);

		return $list;

	}

}
?>
