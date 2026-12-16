<?php
namespace preaccounting;

/**
 * L'historique d'une facture de vente dit son rapprochement et son passage en comptabilité parce que chaque
 * écriture des colonnes qui les portent écrit sa ligne (`selling\HistoryLib::createByPayments()`). Une écriture
 * de plus, qui pose ou retire l'une de ces colonnes sans écrire la ligne, laisse l'historique mentir sans
 * qu'aucun test ne rougisse.
 *
 * **De quoi c'est l'inventaire.** Les fonctions du dépôt, hors tests et scripts de `page/configure/`, dont une
 * instruction écrit sur `payment\Payment` (`Payment::model()->update()` ou `PaymentLib::update()`) l'une des
 * colonnes `cash`, `cashflow` ou `accountingHash`, ou `invoice`, qui fait passer sur une facture un règlement déjà
 * rapproché ou intégré, ou sur `selling\Invoice` (`Invoice::model()->update()` ou
 * `InvoiceLib::update()`) la colonne `accountingHash`. Une fonction se déclare avec la colonne qu'elle écrit,
 * et sa raison dit où sa ligne d'historique est écrite, ou pourquoi elle n'en écrit pas.
 *
 * Le source fait foi : une écriture relevée et non déclarée se déclare ici, après que sa fonction écrit la
 * ligne ou que sa raison dit pourquoi elle n'en a pas. Une déclaration qui ne désigne plus rien se retire.
 *
 * Lancement : dev/test package=preaccounting file=InvoiceHistorySentinel
 */
class InvoiceHistorySentinelTest extends \dev\SentinelTest {

	/** Les colonnes suivies, par classe écrite. */
	const COLUMNS = [
		'payment' => ['cash', 'cashflow', 'accountingHash', 'invoice'],
		'invoice' => ['accountingHash'],
	];

	const DECLARED = [
		'accounting/cash/lib/Cash.l.php:CashLib::restoreByCollection:payment.cash' => 'retrait de caisse : invoice-cash-unreconciled, règlements lus avant l\'écriture de masse',
		'accounting/cash/lib/Cash.l.php:CashLib::restoreLinked:payment.cash' => 'retrait de caisse, ligne par ligne et cagnotte : invoice-cash-unreconciled pour les seuls règlements que le cahier tenait',
		'accounting/cash/lib/Suggestion.l.php:SuggestionLib::importCreate:payment.cash' => 'seule pose du lien au cahier : invoice-cash-reconciled après l\'écriture',
		'accounting/cash/lib/Transaction.l.php:TransactionLib::reconciliate:payment.invoice' => 'relevé par $e[\'invoice\'], posé sur la transaction de caisse et non sur le règlement, que la fonction écrit par ailleurs',
		'accounting/company/lib/Reset.l.php:ResetLib::unlinkCash:payment.cash' => 'remise à zéro des cahiers : invoice-cash-unreconciled, règlements lus avant l\'écriture de masse',
		'accounting/company/lib/Reset.l.php:ResetLib::unlinkCommon:invoice.accountingHash' => 'remise à zéro de la comptabilité : invoice-unaccounted, factures lues avant l\'écriture de masse',
		'accounting/company/lib/Reset.l.php:ResetLib::unlinkCommon:payment.accountingHash' => 'remise à zéro de la comptabilité : invoice-payment-unaccounted, règlements lus avant l\'écriture de masse',
		'accounting/company/lib/Reset.l.php:ResetLib::unlinkCommon:payment.cashflow' => 'remise à zéro de la banque : invoice-bank-unreconciled, règlements lus avant l\'écriture de masse, les rapprochements partant en masse sans deleteInternal()',
		'accounting/journal/lib/Operation.l.php:OperationLib::replaceAccountingHash:invoice.accountingHash' => 'invoice-unaccounted quand le groupe est supprimé ($hashNew à NULL) ; un groupe renommé reste en comptabilité et n\'écrit rien',
		'accounting/journal/lib/Operation.l.php:OperationLib::replaceAccountingHash:payment.accountingHash' => 'invoice-payment-unaccounted quand le groupe est supprimé ($hashNew à NULL) ; un groupe renommé reste en comptabilité et n\'écrit rien',
		'commercialisation/payment/lib/PaymentAccounting.l.php:PaymentAccountingLib::cancelAccounting:payment.accountingHash' => 'dissociation : invoice-payment-unaccounted, règlements lus avant l\'écriture',
		'commercialisation/payment/lib/PaymentAccounting.l.php:PaymentAccountingLib::setImported:payment.accountingHash' => 'invoice-payment-accounted, une ligne par facture et par empreinte (createHistory())',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::associateDepositInvoice:payment.invoice' => 'le règlement d\'acompte passe sur sa facture sans ligne : un rapprochement ou un passage en comptabilité fait avant a été fait sur la vente (décidé le 2026-11-28), la reprise ne l\'attend pas (InvoiceHistoryLib::getGestures()), et son retrait ne s\'écrit pas non plus (HistoryLib::isUndoingSaleGesture())',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::associateFinalInvoice:payment.invoice' => 'les règlements de la vente passent sur la facture sans ligne : un rapprochement ou un passage en comptabilité fait avant a été fait sur la vente (décidé le 2026-11-28), la reprise ne l\'attend pas (InvoiceHistoryLib::getGestures()), et son retrait ne s\'écrit pas non plus (HistoryLib::isUndoingSaleGesture()) ; les copies d\'une facture de plusieurs ventes ne reprennent ni cash ni accountingHash',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::associateInvoicing:payment.invoice' => 'relevé par la lecture de $eInvoicing[\'invoice\'] : la facture des règlements ne change pas, seule invoicing est posée',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::dissociateDepositInvoice:payment.invoice' => 'facture annulée ou supprimée : le règlement revient à la vente, l\'annulation le dit par invoice-canceled, la suppression retire la facture sans écrire de ligne (InvoiceLib::delete()) ; la reprise ne cherche que les règlements qui portent une facture',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::dissociateFinalInvoice:payment.invoice' => 'facture annulée ou supprimée : les règlements reviennent à la vente, l\'annulation le dit par invoice-canceled, la suppression retire la facture sans écrire de ligne (InvoiceLib::delete()) ; la reprise ne cherche que les règlements qui portent une facture',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::replaceCollection:payment.invoice' => 'propriété posée pour la mise à jour d\'un règlement déjà sur cette facture : sa facture ne change pas',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::updatePaid:payment.invoice' => 'propriété posée pour la mise à jour d\'un règlement déjà sur cette facture : sa facture ne change pas',
		'commercialisation/payment/lib/PaymentTransaction.l.php:PaymentTransactionLib::updateCashflow:payment.cashflow' => 'écrit par le rapprochement, dont la ligne est écrite par ReconciliationLib::create() et deleteInternal(), seuls à poser et défaire un rapprochement',
		'commercialisation/selling/lib/Invoice.l.php:InvoiceLib::updateAccountingHash:invoice.accountingHash' => 'pièce de la facture à l\'engagement : invoice-accounted',
	];

	public function init() {

		foreach($this->getPhpTokens(['accountingHash', "'cash'", "'cashflow'", "'invoice'"]) as $file => $tokens) {

			if(str_ends_with($file, '.t.php') or str_contains($file, '/page/configure/') or str_contains($file, '/migration/')) {
				continue;
			}

			foreach(self::findWrites($tokens) as $key => $line) {
				$this->addFoundKey('write', $file, $key, $line);
			}

		}

	}

	public function testEveryWriteIsDeclared(): void {

		$this->assertDeclared('write', self::DECLARED, 'une écriture des colonnes de rapprochement ou de comptabilité d\'un règlement ou d\'une facture écrit sa ligne à l\'historique de la facture');

	}

	/** Le détecteur trouve chaque forme d'écriture, et laisse passer ses voisines. */
	public function testDetector(): void {

		$code = <<<'PHP'
<?php
class X {
	public static function a() {
		\payment\Payment::model()->whereId(1)->update(['cash' => NULL, 'register' => NULL]);
	}
	public static function b() {
		Payment::model()
			->whereAccountingHash($hash)
			->update(['accountingHash' => $hashNew]);
	}
	public static function c() {
		\payment\PaymentLib::update($ePayment, ['cashflow']);
	}
	public static function d() {
		\selling\Invoice::model()->whereStructure($e)->update(['accountingHash' => NULL]);
	}
	public static function e() {
		\cash\Cash::model()->update($e, ['accountingHash' => $hash]);
		\payment\PaymentTransaction::model()->update($e, ['cashflow' => $c]);
		\selling\InvoiceItem::model()->update($e, ['accountingHash' => $hash]);
		$cPayment = \payment\Payment::model()->select(['cash', 'accountingHash'])->getCollection();
		\payment\Payment::model()->update($e, ['amountIncludingVat' => 1]);
	}
	public static function f() {
		\selling\Invoice::model()->update($e, ['cash' => 1]);
		$x = X::class;
	}
	public static function g() {
		$ePayment['cashflow'] = $eCashflow;
		$properties = ['status'];
		PaymentLib::update($ePayment, $properties);
	}
	public static function h() {
		$e['accountingHash'] = $hash;
		Invoice::model()
			->select(['accountingHash'])
			->update($e);
	}
	public static function i() {
		$ePayment['cashflow'] = $eCashflow;
		$cPayment[] = $ePayment;
	}
}
PHP;

		$this->assertEquals([
			'X::a:payment.cash' => 4,
			'X::b:payment.accountingHash' => 7,
			'X::c:payment.cashflow' => 12,
			'X::d:invoice.accountingHash' => 15,
			'X::g:payment.cashflow' => 29,
			'X::h:invoice.accountingHash' => 35,
		], self::findWrites(\dev\SentinelLib::getTokens($code)), 'chaque forme d\'écriture est relevée, et aucune lecture ni autre classe ou colonne');

	}

	/**
	 * Les écritures suivies d'un source, `Classe::fonction:objet.colonne` => ligne. Deux formes :
	 * - une instruction qui écrit l'objet et nomme la colonne, dans le tableau de `update()` ou dans le
	 *   `select()` qui la précède et dit ce que `update($e)` écrit ;
	 * - une colonne posée sur l'élément (`$ePayment['cashflow'] = …`, `$e['accountingHash'] = …`) dans une
	 *   fonction qui écrit l'objet, par la liste de propriétés qu'elle passe ensuite à `update()`.
	 *
	 * @return array<string, int>
	 */
	private static function findWrites(array $tokens): array {

		$found = [];
		$writers = [];
		$assignments = [];

		foreach(self::getStatements($tokens) as [$function, $line, $code]) {

			if(preg_match('/^\$(ePayment\w*|e)\[[\'"]('.implode('|', array_unique(array_merge(...array_values(self::COLUMNS)))).')[\'"]\]=(?!=)/', $code, $match) === 1) {
				$assignments[$function][] = [$match[1], $match[2], $line];
			}

			$object = self::getWrittenObject($code);

			if($object === NULL) {
				continue;
			}

			$writers[$function][$object] = TRUE;

			foreach(self::COLUMNS[$object] as $column) {
				if(preg_match('/[\'"]'.$column.'[\'"]/', $code) === 1) {
					$found[$function.':'.$object.'.'.$column] ??= $line;
				}
			}

		}

		foreach($assignments as $function => $list) {

			foreach($list as [$variable, $column, $line]) {

				$objects = ($variable === 'e') ? array_keys($writers[$function] ?? []) : (isset($writers[$function]['payment']) ? ['payment'] : []);

				foreach($objects as $object) {
					if(in_array($column, self::COLUMNS[$object], TRUE)) {
						$found[$function.':'.$object.'.'.$column] ??= $line;
					}
				}

			}

		}

		ksort($found);

		return $found;

	}

	/** L'objet qu'une instruction écrit, `payment` ou `invoice`, ou NULL pour une lecture ou un autre objet. */
	private static function getWrittenObject(string $code): ?string {

		if(preg_match('/(?<![A-Za-z_])(\\\\?payment\\\\)?Payment::model\(\)(->.*)?->update\(|(?<![A-Za-z_])(\\\\?payment\\\\)?PaymentLib::update\(/s', $code) === 1) {
			return 'payment';
		}

		if(preg_match('/(?<![A-Za-z_])(\\\\?selling\\\\)?Invoice::model\(\)(->.*)?->update\(|(?<![A-Za-z_])(\\\\?selling\\\\)?InvoiceLib::update\(/s', $code) === 1) {
			return 'invoice';
		}

		return NULL;

	}

	/**
	 * Les instructions de chaque fonction, `[Classe::fonction, ligne, code]`, le code sans commentaire ni espace.
	 */
	private static function getStatements(array $tokens): array {

		$statements = [];
		$class = '';
		$classDepth = NULL;
		$function = NULL;
		$functionDepth = NULL;
		$depth = 0;
		$code = '';
		$line = NULL;
		$expectClass = FALSE;
		$expectFunction = FALSE;
		$previous = NULL;

		foreach($tokens as $token) {

			[$type, $text, $tokenLine] = is_array($token) ? $token + [2 => NULL] : [$token, $token, NULL];

			if(in_array($type, [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], TRUE)) {
				continue;
			}

			if($expectClass and $type === T_STRING) {
				$class = $text;
				$expectClass = FALSE;
			}

			if($expectFunction and $type === T_STRING) {
				$function = $class.'::'.$text;
				$expectFunction = FALSE;
			}

			// `X::class` et `new class` ne nomment pas la classe du fichier
			if(in_array($type, [T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM], TRUE) and in_array($previous, [T_DOUBLE_COLON, T_NEW], TRUE) === FALSE) {
				$expectClass = TRUE;
			}

			$previous = $type;

			if($type === T_FUNCTION and $functionDepth === NULL) {
				$expectFunction = TRUE;
			}

			if($type === '{' or $type === T_CURLY_OPEN or $type === T_DOLLAR_OPEN_CURLY_BRACES) {

				$depth++;

				if($function !== NULL and $functionDepth === NULL) {
					$functionDepth = $depth;
					$code = '';
					$line = NULL;
					continue;
				}

			}

			if($type === '}') {

				if($functionDepth !== NULL and $depth === $functionDepth) {
					$function = NULL;
					$functionDepth = NULL;
				}

				$depth--;

			}

			if($functionDepth === NULL) {
				continue;
			}

			if($type === ';') {

				if($code !== '') {
					$statements[] = [$function, $line, $code];
				}

				$code = '';
				$line = NULL;
				continue;

			}

			// Une accolade ouvre ou ferme un bloc : ce qui la précède (if, foreach) n'appartient pas à l'instruction suivante
			if($type === '{' or $type === '}') {
				$code = '';
				$line = NULL;
				continue;
			}

			$line ??= $tokenLine;
			$code .= $text;

		}

		return $statements;

	}

}
?>
