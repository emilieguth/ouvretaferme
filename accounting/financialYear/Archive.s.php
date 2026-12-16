<?php
namespace financialYear;

Class ArchiveSetting extends \Settings {

	const ACCOUNTING_PLAN = 'accounting-plan';
	const VAT_TABLE = 'vat-table';
	const FEC = 'fec';

	//---- BILANS
	const BALANCE_SHEET = 'balance-sheet';
	const OPENING = 'opening';
	const CLOSING = 'closing';

	//---- DOC COMPTABLES
	const SIG = 'sig';
	const INCOME_STATEMENT = 'income-statement';

	//---- IMMOS
	const ASSETS = 'assets';

	//---- BALANCES
	const BALANCE = 'balance';

	//---- ÉCRITURES
	const JOURNAL = 'journal';

	const DOCUMENT_TYPES = [
		self::ACCOUNTING_PLAN, self::VAT_TABLE, self::FEC, self::JOURNAL,
		self::BALANCE_SHEET, self::OPENING, self::CLOSING,
		self::SIG, self::INCOME_STATEMENT,
		self::ASSETS, self::BALANCE,
	];

	// Ce que tient le livre des recettes : ni bilan, ni immobilisations, ni balance, le FEC et la
	// balance ne s'équilibrant pas sans partie double. Le plan comptable et la table de TVA relèvent
	// de la comptabilité complète (décidé le 2026-11-07).
	const CASH_RECEIPTS_TYPES = [
		self::JOURNAL,
	];

	// Les livres d'une année civile, archivés à la clôture qui les rend définitifs et jamais à la
	// demande : un type annuel porte son année (`Document::getYearlyType()`).
	const YEARLY_TYPES = [
		DocumentLib::INCOME_BOOK, DocumentLib::PURCHASE_BOOK,
	];

}
