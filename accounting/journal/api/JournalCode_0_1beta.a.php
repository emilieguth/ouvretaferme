<?php
namespace journal;

class JournalCode_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'entries';

	public function __construct() {

		$this->list('journalCodeList');

		$this->create('journalCode');
		$this->read('journalCode/{id}');
		// `JournalCode::canUpdate()` rend toujours vrai, et la page pose le droit de qui tient la comptabilité sur la
		// structure (journalCode.p.php) : la modification juge aussi `canWrite()`, qui le dit sur le journal
		$this->update('journalCode/{id}', addValidate: ['canWrite']);

		$this->delete('journalCode/{id}');

		$this->element(
			'journal\JournalCode',
			fn() => [
				'id',
				'name', 'code', 'isCustom', 'isBilan', 'color', 'isReversable', 'isDisplayed', 'documentNumberAuto'
			]
		);

	}

	public function getNewModel(\ApiData $data): JournalCodeModel {
		return new JournalCodeModel();
	}

	public function getNewElement(\ApiData $data): JournalCode {
		return new JournalCode();
	}

}
?>
