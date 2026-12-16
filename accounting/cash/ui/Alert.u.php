<?php
namespace cash;

class AlertUi {

	public static function getError(string $fqn): mixed {

		// Le refus de la TVA manquante parle de l'année de la date, qu'une vue ne peut pas aller chercher :
		// la tenue se lit sur l'année de l'écran, que StructureLib::load() pose sur la structure connectée.
		return match($fqn) {

			'Cash::date.check' => s("Indiquez la date de l'opération"),
			// La date reçue s'écrit en toutes lettres : le champ date natif l'affiche dans l'ordre de la langue du
			// navigateur, et une saisie lue jour/mois mais comprise mois/jour ne se reconnaît qu'ainsi
			'Cash::date.past' => fn(Cash $eCash, string $date) => s("Le {date} est une date déjà validée dans ce cahier. Choisissez une date à partir du {firstOpenDate}.", [
				'date' => \util\DateUi::textual($date, \util\DateUi::DATE),
				'firstOpenDate' => \util\DateUi::textual($eCash['register']->getFirstOpenDate(), \util\DateUi::DATE),
			]),
			'Cash::date.future' => s("La date de l'opération ne peut pas être dans le futur"),
			'Cash::date.hasVatMissing' => \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() ?
				s("Indiquez d'abord si la structure était redevable de la TVA sur l'année de cette date.") :
				s("Indiquez d'abord si la structure était redevable de la TVA sur l'exercice de cette date."),
			'Cash::date.yea' => s("Votre cahier de caisse ne peut pas démarrer avant le {value}", \util\DateUi::numeric(\Clock::format('Y-01-01'))),
			'Cash::accountNumber.empty' => s("Vous n'avez pas indiqué de numéro de compte"),
			'Cash::accountNumber.cashReceiptsNature' => s("Choisissez la nature de l'opération"),
			'Cash::accountNumber.asset' => s("Choisissez le compte de l'investissement"),
			'Cash::accountNumber.check', 'Cash::accountNumber.account' => s("Ce numéro de compte ne convient pas pour cette opération"),
			'Cash::accountNumber.bank' => s("Un dépôt ou un retrait bancaire se passe sur un compte de banque ({bank}) ou de virements internes ({transfer})", ['bank' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'transfer' => \account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS]),
			'Cash::accountNumber.notExists' => s("Ce numéro de compte n'existe pas dans votre plan comptable à la date de l'opération"),
			'Cash::vat.withoutProof' => s("Une charge sans justificatif se passe sans TVA déduite"),
			'Cash::accountNumber.missingProof' => s("Rapprochez cette ligne de son justificatif avant de modifier son compte"),
			'Cash::amountIncludingVat.missingProof' => s("Rapprochez cette ligne de son justificatif avant de modifier son montant TTC"),
			'Cash::amountExcludingVat.missingProof' => s("Rapprochez cette ligne de son justificatif avant de modifier son montant HT"),
			'Cash::vatRate.missingProof', 'Cash::vat.missingProof' => s("Rapprochez cette ligne de son justificatif avant de modifier sa TVA"),
			'Cash::accountNumber.register' => s("Ce numéro de compte est celui du cahier de caisse, choisissez le compte de contrepartie de l'opération"),
			'Cash::thirdParty.check', 'Cash::thirdParty.unknown' => s("Choisissez un tiers dans la liste, ou créez-le."),
			'Cash::description.empty' => s("Vous n'avez pas indiqué le motif de l'opération"),
			'Cash::amountIncludingVat.check' => s("Vous devez saisir un montant"),
			'Cash::amountExcludingVat.empty' => s("Vous devez saisir un montant"),
			'Cash::vat.empty' => s("Vous devez saisir un montant de TVA"),
			'Cash::vatRate.empty' => s("Vous devez saisir un taux de TVA"),
			'Cash::vatRate.withoutProof' => s("Une charge sans justificatif se passe sans TVA déduite"),
			'Cash::vatRate.autoLiquidation' => s("Indiquez le taux de TVA français du bien pour calculer la TVA autoliquidée"),
			'Cash::vatAutoLiquidation.accept' => s("Seul un achat d'une structure redevable de la TVA peut déclarer une TVA autoliquidée"),
			'Cash::isWithoutProof.cast' => s("Choisissez comment passer cette dépense sans justificatif"),
			'Cash::isWithoutProof.account' => s("Ce numéro de compte ne correspond pas au traitement choisi pour cette dépense sans justificatif"),
			'Cash::amountConsistency' => s("Le total HT + TVA doit être égal au total TTC"),
			'Cash::amountConsistencyAutoLiquidation' => s("Avec une TVA autoliquidée, le montant HT est le montant payé"),
			'Cash::vatConsistencyAutoLiquidation' => s("Avec une TVA autoliquidée, le montant de TVA est le montant HT multiplié par le taux de TVA"),
			'Cash::date.privateAccount' => s("À cette date, l'opération passe sur le compte courant d'un associé, que cette modification ne choisit pas. Modifiez-la depuis le cahier de caisse."),
			'Cash::date.associationAccount' => s("À cette date, l'opération passe sur un compte de fonds propres de l'association, que cette modification ne choisit pas. Modifiez-la depuis le cahier de caisse."),
			'Cash::date.associationDebit' => s("À cette date, l'exercice suit le plan comptable des associations, où un membre ne prélève pas dans la caisse. Saisissez cette sortie comme un achat ou comme une autre opération de la caisse."),
			'Cash::date.autoLiquidation' => s("À cette date, la structure n'est pas redevable de la TVA et ne peut pas déclarer de TVA autoliquidée"),
			'Cash::accountNumber.autoLiquidation' => s("Ce numéro de compte n'admet pas de TVA autoliquidée"),
			'Cash::isWithoutProof.autoLiquidation' => s("Vous ne déduisez pas de TVA autoliquidée sur une dépense sans justificatif"),
			'Cash::balance.noValue' => s("Veuillez saisir le solde constaté dans la caisse"),
			'Cash::balance.negative' => s("Le nouveau solde ne peut pas être négatif"),
			'Cash::date.correctionBefore' => fn(Cash $eCash) => s("La correction ne peut pas être datée avant le {date}.", ['date' => \util\DateUi::numeric($eCash['register']['initialCorrectionDates']['min'])]),
			'Cash::date.correctionDraft' => fn(Cash $eCash) => s("La correction ne peut pas être datée après le {date}, date de la première opération non validée.", ['date' => \util\DateUi::numeric($eCash['register']['initialCorrectionDates']['max'])]),
			'Cash::expected.check' => fn(\cash\Register $e) => CashUi::getInitialTexts($e)['missing'],
			'Cash::expected.same' => s("Ce montant est déjà celui du solde initial, il n'y a rien à corriger."),
			'Cash::expected.negative' => fn(\cash\Register $e) => CashUi::getInitialTexts($e)['negative'],
			'Transaction::groupGap' => fn(float $gap, float $max) => s("L'écart de {gap} dépasse l'écart maximum de {max} réglé pour votre structure. Cochez les autres transactions qui paient cette vente.", ['gap' => \util\TextUi::money($gap), 'max' => \util\TextUi::money($max)]),
			'Transaction::group' => s("Cochez au moins deux transactions, dont le total ne dépasse pas la vente de plus de {value}.", \util\TextUi::money(CashSetting::PARTNER_MANUAL_GAP_MAX)),
			'Cash::importSumupMarketLinked' => s("Ce cahier de caisse est relié à votre compte {icon} SumUp : les ventes de ce marché y entrent par leurs transactions, une fois rapprochées.", ['icon' => PartnerUi::getLogo(Import::SUMUP)]),
			'Cash::importWithoutTransaction' => s("Ce cahier de caisse suit votre compte en ligne : ce règlement y entrera par sa transaction, qui n'a pas encore été retrouvée."),
			'Cash::importOverpaidWallet' => fn(\structure\Structure $eStructure) => s("Le trop-perçu de ce règlement est versé dans la cagnotte du client. Pour l'importer, renseignez le numéro de compte des cagnottes <link>dans vos réglages de vente</link>.", ['link' => '<a href="/selling/configuration:updateWallet?id='.$eStructure['id'].'">']),
			'Cash::importPayoutManual' => s("Ce versement est déjà dans le cahier de caisse, saisi à la main. Rapprochez cette opération bancaire de la ligne saisie plutôt que de l'importer une seconde fois."),
			'Cash::ignoreSumupMarket' => s("Un marché réglé par {icon} SumUp ne s'ignore pas en entier : ignorez ses ventes une à une.", ['icon' => PartnerUi::getLogo(Import::SUMUP)]),
			'Cash::ignoreSplitMarket' => s("Ce marché a déjà des ventes au cahier de caisse ou rapprochées en banque : ignorez celles qui restent une à une."),
			'Cash::ignoreAwaiting' => s("Cette vente peut encore être rapprochée par l'import d'un cahier relié, elle ne peut donc pas être ignorée pour le moment."),
			'Cash::amountTooMuch' => s("Le montant ne peut pas excéder le montant à rapprocher"),
			'Cash::proofStatus.check' => s("Choisissez si un justificatif manque ou n'est pas requis."),
			'Cash::proofStatus.justified' => s("Cette opération porte déjà un justificatif."),
			'Cash::proofReason.check', 'Cash::proofReason.required' => s("Choisissez un motif."),
			'Cash::proofReasonText.check' => s("La raison est trop longue."),
			'Cash::proofReasonText.required' => s("Indiquez pourquoi le justificatif manque."),

			'Register::status.accountHeld' => fn(\cash\Register $e) => s("Le <link>{register}</link> enregistre déjà ses écritures sur le compte {account}. Deux cahiers actifs ne peuvent pas partager un compte. Choisissez un autre compte pour ce cahier avant de le réactiver.", [
				'link' => '<a href="'.\structure\StructureUi::urlCash($e['eRegisterHolder']).'">',
				'register' => RegisterUi::getNameText($e['eRegisterHolder']),
				'account' => encode($e['eRegisterHolder']['accountNumber'])
			]),
			'Register::status.accountUsed' => fn(\cash\Register $e) => s("Il y a déjà des écritures sur le compte {value}. Choisissez un autre compte pour ce cahier avant de le réactiver.", encode($e['accountNumber'])),
			'Register::status.paymentTaken' => s("Des règlements de ce cahier en ont été détachés ou sont intégrés dans un autre cahier de caisse. Le réactiver ferait entrer ces encaissements deux fois en comptabilité."),
			'Register::status.methodReceived' => fn(\cash\Register $e) => s("Les règlements {method} sont importés dans le <link>{register}</link>. Décochez ce mode de règlement dans ce cahier avant de réactiver celui-ci.", [
				'method' => '« '.encode($e['paymentMethod']['name']).' »',
				'register' => RegisterUi::getNameText($e['eRegisterReceiver']),
				'link' => '<a href="'.\structure\StructureUi::urlCash($e['eRegisterReceiver']).'">',
			]),
			'Register::paymentMethodsReceived.check' => s("Un cahier de caisse actif tient déjà ce mode de règlement, ou un autre cahier importe déjà ses règlements."),
			'Register::paymentMethodsReceived.draft' => fn(\cash\Register $e) => p(
				"Des opérations à valider sont encore enregistrées aux règlements {methods}. Validez-les ou supprimez-les avant de décocher ce mode de règlement.",
				"Des opérations à valider sont encore enregistrées aux règlements {methods}. Validez-les ou supprimez-les avant de décocher ces modes de règlement.",
				$e['cMethodDraft']->count(),
				['methods' => implode(', ', $e['cMethodDraft']->makeArray(fn(\payment\Method $eMethod) => '« '.encode($eMethod['name']).' »'))]
			),
			'Register::status.stripeTaken' => s("Un autre cahier de caisse reçoit déjà vos transactions {icon} Stripe. Désactivez-le avant de réactiver celui-ci.", ['icon' => \Asset::icon('stripe')]),
			'Register::closing.removed' => s("Un cahier de caisse n'a plus de mode de validation. Tous les cahiers valident par mois, jusqu'au dernier jour d'un mois fini."),
			'Register::paymentMethod.check' => s("Ce mode de règlement n'est pas disponible : il est désactivé, ou déjà utilisé par un autre cahier de caisse."),
			'Register::paymentMethod.bank' => fn(\cash\Register $e) => RegisterUi::getBankRequiredReason($e['partnerWithoutBank']).' <a href="'.RegisterUi::getBankRequiredUrl($e['cBankAccount']).'">'.RegisterUi::getBankRequiredGesture($e['cBankAccount']).'</a>',
			'Register::hasAccounts.stripeCash' => fn(\cash\Register $e) => s("Ce cahier de caisse {icon} Stripe enregistre ses opérations sur un compte de caisse ({account}). Passez-le d'abord sur un compte 517 ou 511, puis enregistrez le changement.", [
				'icon' => \Asset::icon('stripe'),
				'account' => encode($e['accountNumber'])
			]),
			'Register::accountNumber.check', 'Register::accountNumber.accounts' => s("Indiquez le numéro de compte de la caisse, à choisir parmi les comptes {value}", join(', ', CashSetting::CLASSES)),
			'Register::accountNumber.held' => fn(\cash\Register $e) => s("Le <link>{register}</link> enregistre déjà ses écritures sur le compte {account}. Deux cahiers actifs ne peuvent pas partager un compte.", [
				'link' => '<a href="'.\structure\StructureUi::urlCash($e['eRegisterHolder']).'" target="_blank">',
				'register' => RegisterUi::getNameText($e['eRegisterHolder']),
				'account' => encode($e['eRegisterHolder']['accountNumber'])
			]).RegisterUi::getAccountProposedLink($e['eAccountProposed']),
			'Register::accountNumber.stripeCash' => s("Un cahier de caisse {icon} Stripe ne peut pas enregistrer ses écritures sur un compte de caisse ({cash}). Choisissez un compte 511 ou 517.", ['icon' => \Asset::icon('stripe'), 'cash' => \account\AccountSetting::CASH_ACCOUNT_CLASS]),
			'Register::accountNumber.stripeCashCreate' => s("Un nouveau cahier de caisse {icon} Stripe ne peut pas enregistrer ses écritures sur un compte de caisse ({cash}). Choisissez un compte 511 ou 517.", ['icon' => \Asset::icon('stripe'), 'cash' => \account\AccountSetting::CASH_ACCOUNT_CLASS]),
			'Register::accountNumber.openingBalance' => fn(\cash\Register $e) => s("La part de ce cahier sur le compte de caisse {account} ne peut pas être reportée sur son nouveau compte tant que votre exercice ouvert attend son bilan d'ouverture. <link>Réalisez le bilan d'ouverture</link>, puis changez de compte.", [
				'account' => encode($e['accountNumber']),
				'link' => '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:open').'&id='.$e['eFinancialYearWaiting']['id'].'">'
			]),
			'Register::status.openingBalance' => fn(\cash\Register $e) => s("La part de ce cahier sur le compte de caisse {account} ne peut pas être reportée sur le nouveau compte qu'il recevrait en étant réactivé tant que votre exercice ouvert attend son bilan d'ouverture. <link>Réalisez le bilan d'ouverture</link>, puis réactivez le cahier.", [
				'account' => encode($e['accountNumber']),
				'link' => '<a href="'.\structure\StructureUi::urlConnected('/financialYear/:open').'&id='.$e['eFinancialYearWaiting']['id'].'">'
			]),
			'Register::accountNumber.used' => fn(\cash\Register $e, string $accountNumber) => s("Il y a déjà des écritures sur le compte {account}. Vérifiez le <link>solde au grand livre</link> pour l'utiliser comme solde initial, et vérifiez physiquement votre caisse.", [
				'account' => encode($accountNumber),
				'link' => '<a href="'.\structure\StructureUi::urlJournal(eFinancialYear: $e['eFinancialYearUsed']).'/grand-livre?accountLabel='.encode($e['accountLabelUsed']).'" target="_blank">'
			]).RegisterUi::getAccountProposedLink($e['eAccountProposed']),
			'Register::bankAccountNumber.check', 'Register::bankAccountNumber.accounts' => s("Indiquez un numéro de compte de banque ({bank}) ou de virements internes ({transfer})", ['bank' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'transfer' => \account\AccountSetting::FINANCIAL_INTERNAL_TRANSFER_CLASS]),
			'Register::feeAccountNumber.check', 'Register::feeAccountNumber.class' => fn(\cash\Register $e) => $e['isCashReceipts'] ?
				s("Indiquez un numéro de compte d'achats, à choisir parmi les comptes {value}", \account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS) :
				s("Indiquez un numéro de compte de frais bancaires, à choisir parmi les comptes {value}", \account\AccountSetting::CHARGE_BANK_ACCOUNT_CLASS),

			'Register::fromDate.notLinkable' => fn(\cash\Register $e, array $bound, bool $isLinkable) => $isLinkable ?
				s("Les transactions ne peuvent être reprises qu'à partir du {value}.", \util\DateUi::numeric($bound['date'])) :
				new RegisterUi()->getLinkLater($e, $bound['date'], $bound['dateLastValid']),

			'Register::stripeUnreachable' => s("Impossible de se connecter à votre compte {icon} Stripe. Veuillez réessayer ultérieurement.", ['icon' => \Asset::icon('stripe')]),
			'Register::linkStripeBalance' => s("Le solde de votre compte {icon} Stripe ne correspond pas à celui de ce cahier de caisse : désactivez-le et créez-en un nouveau, qui s'ouvrira sur le bon solde.", ['icon' => \Asset::icon('stripe')]),
			'Register::linkStripeCash' => fn(\cash\Register $e) => RegisterUi::getLinkStripeCash($e),
			'Register::linkSumupBalance' => s("Le solde à recevoir de votre compte {icon} SumUp ne correspond pas à celui de ce cahier de caisse : désactivez-le et créez-en un nouveau, qui s'ouvrira sur le solde à recevoir de votre compte SumUp.", ['icon' => PartnerUi::getLogo(Import::SUMUP)]),
			'Register::closeTransactionWaiting' => s("Des transactions de cette période attendent encore d'être rapprochées. Traitez-les avant de valider, sinon leur montant manquera définitivement à votre cahier."),
			'Register::closeBalanceNegative' => function(\cash\Register $e) {

				// Le seul cahier relié que le négatif retient est celui qui tient un compte de caisse en comptabilité complète
				if($e->isStripeLinked()) {
					return RegisterUi::getCashAccountNegative($e);
				}

				return s("La caisse passe en négatif au cours de cette période, ce qui est impossible dans la réalité : il manque une recette ou un montant est erroné. Corrigez vos saisies avant de valider.");

			},
			'Register::closeImportBehind' => function(\cash\Register $e) {

				$partner = match($e->getPartner()) {
					\cash\Import::STRIPE => \Asset::icon('stripe').' Stripe',
					\cash\Import::SUMUP => PartnerUi::getLogo(Import::SUMUP).' SumUp',
				};

				return s("Les transactions de votre compte {partner} ne sont pas encore importées jusqu'à cette date : synchronisez votre compte avant de valider, sinon elles ne pourront plus entrer dans ce cahier.", ['partner' => $partner]);

			},
			'Register::closeStripeGap' => s("Le solde de votre cahier ne correspond pas à celui de votre compte {icon} Stripe. Valider figerait cet écart, car une période validée n'accepte plus aucune écriture : synchronisez votre compte et rattachez ce qui manque avant de valider.", ['icon' => \Asset::icon('stripe')]),

			// « Confirmer les propositions » quand des propositions restent faute de connexion à la plateforme agréée
			// (`TransactionLib::reconciliateProposed()`) : le succès des rapprochées et les retenues, avec le lien de
			// `invoicing\Event::expired`, dans un seul bandeau qui reste jusqu'à ce qu'on le ferme. Un succès à part se
			// poserait au même endroit que lui, dessous, et se fermerait seul
			'Transaction::reconciliatedProposedWaiting' => fn(string $success, int $reconciled, int $waiting) => AlertUi::getSuccess($success, [$reconciled]).'<br />'.p("{value} transaction reste à rapprocher, car la connexion avec {pdp} ne fonctionne plus. <link>Reconnectez-vous depuis vos paramètres de facturation électronique</link>", "{value} transactions restent à rapprocher, car la connexion avec {pdp} ne fonctionne plus. <link>Reconnectez-vous depuis vos paramètres de facturation électronique</link>", $waiting, [
				'pdp' => \invoicing\PlatformUi::name(),
				'link' => '<a href="'.\structure\StructureUi::urlSettingsInvoicing(\structure\Structure::getConnected()).'">',
			]),

			'Archive::to.consistency' => s("La date de fin ne peut pas être antérieure à la date de début"),
			'Archive::to.interval' => s("Vous ne pouvez pas gérer d'archive sur une période supérieure à un an"),
			'Archive::to.notOver' => s("Une archive ne se génère que sur une période terminée, choisissez une date de fin antérieure à aujourd'hui"),
			'Archive::to.draft' => s("Des opérations de vos cahiers de caisse sont encore à valider sur cette période, validez-les ou supprimez-les avant de générer l'archive"),

			default => null

		};

	}

	public static function getSuccess(string $fqn, array $options = []): ?string {

		return match($fqn) {

			'Archive::created' => s("L'archive a bien été générée."),

			'Cash::created' => s("L'opération a bien été ajoutée"),
			'Cash::updated' => s("L'opération a bien été mise à jour"),
			'Cash::updatedBalance' => s("Le solde du cahier de caisse a bien été mis à jour"),
			'Cash::updatedInitial' => s("Le solde initial du cahier de caisse a bien été corrigé"),
			'Cash::deleted' => s("L'opération a bien été supprimée"),
			'Cash::imported' => s("L'opération a bien été importée"),
			'Cash::ignored' => s("L'opération n'est plus proposée dans vos cahiers de caisse"),
			'Cash::ignoreCancelled' => s("L'opération est de nouveau proposée dans vos cahiers de caisse"),
			'Cash::proofNotRequired' => s("L'opération est marquée sans justificatif requis"),
			'Cash::proofMissing' => s("L'opération est marquée justificatif manquant"),
			'Cash::proofUnmarked' => s("La marque de l'opération est retirée"),

			'Register::created' => s("Le cahier de caisse a bien été créé"),
			'Register::updated' => s("Le cahier de caisse a bien été paramétré"),
			'Register::updatedInitial' => s("Le cahier de caisse a bien été paramétré et son solde initial a été reporté sur le nouveau compte"),
			'Register::updatedInitialKept' => s("Le cahier de caisse a bien été paramétré, mais son solde initial n'a pas été reporté sur le nouveau compte, car le solde du compte 53 a changé entre-temps"),
			'Register::updatedClosed' => ($options === []) ?
				s("Les opérations ont bien été validées") :
				RegisterUi::getClosedSuccess($options[0], FALSE, $options[1], $options[2]),
			'Register::updatedClosedCashReceipts' => ($options === []) ?
				s("Les opérations ont bien été validées, elles sont à importer dans le livre des recettes") :
				RegisterUi::getClosedSuccess($options[0], TRUE, $options[1], $options[2]),
			'Register::deleted' => s("Le cahier de caisse a bien été supprimé"),
			'Register::linked' => s("Le cahier de caisse a bien été lié à votre compte {partner}", ['partner' => PartnerUi::getName($options[0])]),
			'Register::linkedWithError' => s("Le cahier de caisse a bien été lié à votre compte {partner}, mais la récupération des transactions a échoué. Elle sera retentée automatiquement.", ['partner' => PartnerUi::getName($options[0])]),

			'Transaction::reconciliated' => s("La transaction a bien été rapprochée"),
			'Transaction::reconciliatedGroup' => s("Les transactions ont bien été rapprochées de la vente"),
			'Transaction::reconciliatedProposed' => ($options[0] === 0) ?
				s("Aucune transaction n'a pu être rapprochée") :
				p("{value} transaction a bien été rapprochée", "{value} transactions ont bien été rapprochées", $options[0]),
			'Transaction::reconciliationCanceled' => s("Le rapprochement a bien été annulé, la transaction est de nouveau à rapprocher"),
			'Transaction::refreshed' => s("Les transactions ont bien été actualisées"),

			'Cash::deletedSale' => s("La vente est retirée du cahier de caisse."),
			'Cash::deletedInvoice' => s("La facture est retirée du cahier de caisse."),
			'Cash::deletedCreditNote' => s("L'avoir est retiré du cahier de caisse."),

			default => null

		};


	}

}
?>
