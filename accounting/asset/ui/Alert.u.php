<?php
namespace asset;

Class AlertUi {

	public static function getError(string $fqn, array $options = []): mixed {

		return match($fqn) {

			'Asset::description.check' => s("Indiquez le libellé de l'immobilisation, en {value} caractères au plus.", Asset::model()->getPropertyRange('description')[1]),
			'Asset::amount.check' => s("Le montant de cession est obligatoire"),
			'Asset::date.check' => s("La date de cession est obligatoire"),
			'Asset::endedDate.financialYear' => s("La date de sortie doit tomber dans un exercice comptable ouvert."),
			'Asset::endedDate.closed' => s("Cet exercice a déjà été clôturé une fois, une sortie de l'actif ne peut plus être datée dans cet exercice."),
			'Asset::endedDate.beforeSale' => s("La date de cession ne peut pas précéder le {value}, date de l'encaissement de la vente. Pour une vente livrée avant son paiement, supprimez d'abord l'écriture du {value}.", \util\DateUi::numeric($options['dateSold'])),
			'Asset::status.check' => s("Le motif de cession est obligatoire"),
			'Asset::disposalReason.missing' => s("Le motif de sortie est obligatoire"),
			'Asset::disposalReason.financial' => s("L'apport en société et le sinistre ne sont pas proposés pour des titres. Choisissez un autre motif de sortie."),
			'Asset::amountSold.missing' => s("Ce motif de sortie demande un montant : prix de vente, valeur d'apport ou valeur vénale selon le cas"),
			'Asset::endedDate.beforeResume' => s("Vous avez repris cette immobilisation dans {siteName} au {value}, premier jour de son exercice de reprise. Datez sa sortie de ce jour ou d'un jour suivant.", \util\DateUi::numeric($options[0]['resumeDate'])),
			'Asset::endedDate.withdrawalCompany' => s("Une société n'a pas de patrimoine privé où retirer un bien. Choisissez plutôt la reprise par un associé."),
			'Asset::accountNumber.titles' => s("Les titres reçus se rangent dans un compte de titres de participation (26) ou d'autres immobilisations financières (27)."),
			'Asset::indemnityDate.check' => s("La date d'accord de l'assureur n'est pas une date valide"),
			'Asset::indemnityDate.required' => s("Indiquez la date à laquelle l'assureur a accordé l'indemnité"),
			'Asset::indemnityDate.beforeEnded' => s("L'assureur ne peut pas accorder l'indemnité avant la date du sinistre ou du vol"),
			'Asset::indemnityDate.financialYear' => s("La date d'accord de l'assureur doit tomber dans un exercice ouvert"),
			'Asset::vatRate.missing' => s("Indiquez le taux de TVA de la vente, 0 si elle n'est pas taxée"),
			'Asset::vatReversal.check' => s("Le montant de TVA à reverser doit être un nombre positif ou nul"),
			'Asset::vatRate.check' => s("Le taux de TVA de la vente doit être compris entre {min} et {max} %", ['min' => Asset::model()->getPropertyRange('vatRate')[0], 'max' => Asset::model()->getPropertyRange('vatRate')[1]]),
			'Asset::amortizableBase.checkValue' => s("La base amortissable ne peut être supérieure à la valeur de l'immobilisation"),
			'Asset::value.check' => s("La valeur d'acquisition doit être comprise entre 0 et {value}", \util\TextUi::money(Asset::model()->getPropertyRange('value')[1])),
			'Asset::economicDuration.degressive' => s("La durée doit être au moins égale à 3 ans en cas d'amortissement dégressif"),
			'Asset::fiscalDuration.degressive' => s("La durée fiscale doit être au moins égale à 3 ans en cas d'amortissement dégressif"),
			'Asset::economicDuration.tooLong' => s("La durée d'amortissement ne peut pas dépasser {value} mois", AssetSetting::AMORTIZATION_DURATION_MAX),
			'Asset::fiscalDuration.unexpected' => s("La durée fiscale doit être supérieure à zéro."),
			'Asset::fiscalDuration.missing' => s("Indiquez la durée fiscale de l'immobilisation."),
			'Asset::fiscalDuration.tooLong' => s("La durée d'amortissement fiscale ne peut pas dépasser {value} mois", AssetSetting::AMORTIZATION_DURATION_MAX),
			'Asset::startDate.missing' => s("La date de mise en service est nécessaire pour les calculs des amortissements linéaires"),
			'Asset::startDate.inconsistency' => s("La date de mise en service doit être postérieure à la date d'acquisition."),
			'Asset::startDate.future' => s("La date de mise en service doit être passée."),
			'Asset::acquisitionDate.future' => s("La date de mise en service doit être passée."),
			'Asset::startDate.closed' => s("Cette date de mise en service tombe dans un exercice clôturé, dont la clôture a écrit les dotations sans cette immobilisation. Ouvrez « L'amortissement de cette immobilisation a déjà commencé » et choisissez l'exercice de reprise."),
			'Asset::startDate.resumeObsolete' => s("Avec ces dates, l'immobilisation n'aurait plus rien à réintégrer au {value}, début de l'exercice de reprise. Gardez les dates d'origine, ou contactez-nous pour retirer la réintégration.", \util\DateUi::numeric($options['resumeDate'], \util\DateUi::DATE)),
			'Asset::resumeDate.inconsistent' => s("Acquise après le début de cet exercice, ou mise en service à partir de ce jour en linéaire, l'immobilisation n'a rien à réintégrer. Retirez l'exercice, ou corrigez ses dates."),
			'Asset::resumeDate.notOpen' => s("Une immobilisation se réintègre au premier jour d'un exercice ouvert."),
			'Asset::resumeDate.required' => s("Cette immobilisation finit de s'amortir avant votre premier exercice : ouvrez « L'amortissement de cette immobilisation a déjà commencé » et choisissez l'exercice de reprise, sans quoi son amortissement passé serait ignoré"),
			'Revision::date.inconsistent' => s("La modification porte au premier jour de l'exercice en cours, qui doit être ouvert"),
			'Revision::durationNew.check' => s("La durée d'amortissement doit être comprise entre 1 et {value} mois", AssetSetting::AMORTIZATION_DURATION_MAX),
			'Allocation::grant.check' => s("La subvention est introuvable ou n'en est pas une"),
			'Allocation::asset.check' => s("Une subvention ne se rattache qu'à une immobilisation amortissable, et pas à une autre subvention"),
			'Ancillary::incomeCategory.check', 'Ancillary::incomeCategory.declared' => s("Choisissez une catégorie de revenu que porte déjà un compte de l'activité annexe de cet exercice"),
			'Ancillary::partPercent.check' => s("La part doit être supérieure à zéro, sans dépasser 100 %"),
			'Allocation::amount.check', 'Allocation::amount.remaining' => s("Le montant doit être supérieur à zéro, sans dépasser ni la base amortissable du bien financé, ni ce qui reste à affecter sur la subvention"),
			'Depreciation::amount.check', 'Depreciation::amount.ceiling' => s("Le montant doit être supérieur à zéro, sans dépasser la valeur nette comptable du bien pour une dotation, ni ce qui reste reprenable pour une reprise"),
			'Depreciation::amount.goodwill' => s("Vous ne pouvez pas reprendre la dépréciation d'un fonds commercial. Elle reste au bilan jusqu'à la sortie du fonds, qui la solde."),
			'Depreciation::amount.disposed' => s("Ce bien est sorti de l'actif le {value}. Il ne peut plus recevoir de dotation ni de reprise de dépréciation.", \util\DateUi::numeric($options[0]['asset']['endedDate'])),
			'Depreciation::nonDeductible.check', 'Depreciation::nonDeductible.ceiling' => s("La part non déductible doit être positive ou nulle, sans dépasser le montant de la dépréciation"),
			'Depreciation::reason.check', 'Depreciation::reason.required' => s("Le motif est obligatoire pour justifier la dépréciation"),
			'Depreciation::type.check' => s("La nature de la dépréciation est obligatoire"),
			'Depreciation::way.check' => s("Le sens du mouvement est obligatoire"),
			'Revision::durationNew.degressive' => s("La durée doit être au moins égale à 3 ans en cas d'amortissement dégressif"),
			'Asset::economicMode.incompatible' => s("Le numéro de compte sélectionné ne permet pas d'amortissement"),
			'Asset::fiscalMode.incompatible' => s("Le numéro de compte sélectionné ne permet pas d'amortissement"),
			'Asset::fiscalAmortizationBefore.check' => s("Indiquez un montant positif."),
			'Asset::fiscalAmortizationBefore.resumed' => s("Une immobilisation réintégrée porte déjà son amortissement passé dans le montant repris. Retirez l'exercice de reprise ou les amortissements déduits."),
			'Asset::fiscalAmortizationBefore.inconsistent' => s("Les amortissements déduits ne peuvent pas dépasser la valeur d'acquisition."),
			'Asset::fiscalAmortizationBefore.before2016' => s("Pour une immobilisation mise en service avant 2016, indiquez les amortissements déduits fiscalement avant le régime réputé."),
			'Asset::reputedFrom.check' => s("Indiquez une date valide."),
			'Asset::reputedFrom.missing' => s("Indiquez la date à partir de laquelle les amortissements sont réputés."),
			'Asset::reputedFrom.outOfRange' => s("Choisissez une date comprise entre la mise en service et le début de votre premier exercice, à partir du 1er janvier 2016."),
			'Asset::economicAmortization.inconsistent' => s("Le montant déjà amorti ne peut pas excéder le montant à amortir (Valeur acquisition - Valeur résiduelle)"),
			'Asset::economicAmortization.notAllowed' => s("Il ne peut pas y avoir de montant déjà amorti pour une immobilisation sans amortissement"),
			'Asset::economicAmortization.reintegrated' => s("Le montant déjà amorti, dérogatoire compris, ne peut pas être inférieur à l'excédent réintégré restant à déduire."),
			'Asset::economicAmortization.unresumed' => s("Un montant déjà amorti demande une date de reprise."),
			'Asset::excessAmortization.unresumed' => s("Un amortissement dérogatoire déjà passé demande une date de reprise."),
			'Asset::economicAmortization.tooMuch' => s("Le montant déjà amorti ne peut pas excéder la valeur de l'immobilisation"),
			'Asset::Operation.alreadyLinked' => s("L'immobilisation doit être rattaché uniquement à des écritures comptables qui n'ont pas encore de fiche d'immobilisation. N'avez-vous pas fait une erreur ?"),
			'Asset::accountLabel.check', 'Asset::accountLabel.class' => s("Indiquez le même numéro de compte que l'écriture à laquelle cette immobilisation est rattachée."),
			'Asset::accountLabels.check' => s("Indiquez le même numéro de compte que les écritures auxquelles cette immobilisation est rattachée."),
			'Asset::accountNumber.check', 'Asset::accountNumber.asset' => s("Indiquez un numéro de compte valide."),
			'Asset::accountNumber.grant' => s("Une subvention d'équipement ne s'inscrit pas au registre des immobilisations du livre des recettes, qui ne tient que les biens de l'exploitation."),
			'Asset::accountNumber.cashReceipts' => s("Un bien du livre des recettes n'a pas d'étape « en cours » et ne se déprécie pas. Choisissez le compte d'immobilisation du bien lui-même."),
			'Asset::accountLabel.consistency' => s("Le numéro de compte doit commencer par celui du compte choisi."),
			'Asset::accountNumberOperation.check' => s("Indiquez le même compte que l'opération à laquelle cette immobilisation est rattachée."),
			'Asset::acquisitionDate.closed' => s("Veuillez indiquer une date d'acquisition qui correspond à un exercice ouvert."),
			'Asset::accountNumberOperations.check' => s("Indiquez le même compte que les opérations auxquelles cette immobilisation est rattachée."),
			'Asset::fiscalDuration.range' => s("La durée d'amortissement fiscale doit respecter la fourchette de durées recommandées."),
			'Asset::residualValue.inconsistent' => s("La valeur résiduelle ne peut excéder la valeur de l'immobilisation."),
			'Asset::attach.needsAdd' => s("Le montant de l'écriture doit être ajouté à la valeur totale de l'immobilisation"),
			'Expense::asset.check' => s("Choisissez une immobilisation."),
			'Expense::asset.eligible' => s("Une subvention ou une immobilisation en cours ne reçoit pas de frais."),
			'Expense::operation.check' => s("Choisissez une ligne de charge."),
			'Expense::operation.eligible' => s("Seule une ligne de charge reçoit un frais, hors dotations et impôt sur les bénéfices, et pas une ligne déjà ajoutée à la valeur d'une immobilisation."),
			'Expense::operation.date' => s("Cette écriture est postérieure à la sortie du bien, elle ne peut plus lui être imputée."),
			'Expense::operation.duplicate' => s("Cette ligne est déjà imputée à ce bien."),
			'Expense::operation.empty' => s("Choisissez au moins une ligne de charge."),
			'Expense::amount.check' => s("Indiquez un montant valide."),
			'Expense::amount.sign' => s("Le montant imputé est positif sur une dépense et négatif sur un avoir."),
			'Expense::amount.ceiling' => fn(float $remaining) => ($remaining === 0.0) ? s("Cette ligne est déjà entièrement imputée.") : s("Il reste {value} à imputer sur cette ligne.", \util\TextUi::money(abs($remaining))),

			default => null,
		};

	}

	public static function getSuccess(string $fqn): ?string {

		return match($fqn) {

			'Asset::asset.deleted' => s("L'immobilisation a bien été supprimée."),
			'Asset::asset.created' => s("L'immobilisation a bien été enregistrée"),
			'Asset::grant.created' => s("La subvention a bien été enregistrée"),
			'Asset::asset.updated' => s("L'immobilisation a bien été modifiée"),
			'Asset::grant.updated' => s("La subvention a bien été modifiée"),
			'Asset::disposed' => s("L'immobilisation a bien été cédée"),
			'Asset::disposedPartially' => s("La partie cédée a bien été sortie, et une nouvelle fiche porte la part conservée"),
			'Asset::sold' => s("L'écriture de vente a bien été créée"),
			'Revision::created' => s("La durée d'amortissement a bien été modifiée"),
			'Revision::deleted' => s("La durée d'origine a bien été rétablie, le plan retrouve sa forme initiale"),
			'Ancillary::created' => s("L'immobilisation a bien été affectée à l'activité annexe pour cet exercice"),
			'Ancillary::deleted' => s("L'immobilisation n'est plus affectée à l'activité annexe pour cet exercice"),
			'Allocation::created' => s("L'immobilisation a bien été rattachée à la subvention"),
			'Allocation::deleted' => s("Le rattachement a bien été supprimé"),
			'Depreciation::created' => s("La dépréciation a bien été enregistrée"),
			'Depreciation::recovered' => s("La reprise de dépréciation a bien été enregistrée"),
			'Asset::attached' => s("L'immobilisation a bien été liée à l'écriture comptable"),
			'Asset::grantAttached' => s("La subvention a bien été liée à l'écriture comptable"),
			'Asset::unattached' => s("L'immobilisation et l'écriture comptable ont bien été dissociées"),
			'Asset::grantUnattached' => s("La subvention et l'écriture comptable ont bien été dissociées"),
			'Expense::created' => s("Le frais a bien été imputé."),
			'Expense::createdSeveral' => s("Les frais ont bien été imputés."),
			'Expense::updated' => s("Le montant imputé a bien été modifié."),
			'Expense::deleted' => s("Le frais a bien été retiré, l'écriture reste inchangée."),

			default => null,

		};


	}

}

?>
