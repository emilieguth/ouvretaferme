<?php
namespace company;

abstract class ProofEmailHistoryElement extends \Element {

	use \FilterElement;

	private static ?ProofEmailHistoryModel $model = NULL;

	const UNKNOWN_ADDRESS = 'unknown-address';
	const NO_RECIPIENT = 'no-recipient';
	const CLOSED = 'closed';
	const NO_SENDER = 'no-sender';
	const SPAM = 'spam';

	public static function getSelection(): array {
		return ProofEmailHistory::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProofEmailHistoryModel {
		if(self::$model === NULL) {
			self::$model = new ProofEmailHistoryModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ProofEmailHistory::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProofEmailHistoryModel extends \ModuleModel {

	protected string $module = 'company\ProofEmailHistory';
	protected string $package = 'company';
	protected string $table = 'companyProofEmailHistory';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'structure' => ['element32', 'structure\Structure', 'null' => TRUE, 'cast' => 'element'],
			'proofAddress' => ['element32', 'company\ProofAddress', 'null' => TRUE, 'cast' => 'element'],
			'recipient' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'fromEmail' => ['text8', 'collate' => 'general', 'null' => TRUE, 'cast' => 'string'],
			'spamScore' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => -999.99, 'max' => 999.99, 'null' => TRUE, 'cast' => 'float'],
			'reason' => ['enum', [\company\ProofEmailHistory::UNKNOWN_ADDRESS, \company\ProofEmailHistory::NO_RECIPIENT, \company\ProofEmailHistory::CLOSED, \company\ProofEmailHistory::NO_SENDER, \company\ProofEmailHistory::SPAM], 'null' => TRUE, 'cast' => 'enum'],
			'messageKey' => ['textFixed', 'min' => 40, 'max' => 40, 'charset' => 'ascii', 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'structure', 'proofAddress', 'recipient', 'fromEmail', 'spamScore', 'reason', 'messageKey', 'createdAt'
		]);

		$this->propertiesToModule += [
			'structure' => 'structure\Structure',
			'proofAddress' => 'company\ProofAddress',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['messageKey'],
			['structure'],
			['createdAt']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'reason' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ProofEmailHistoryModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProofEmailHistoryModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProofEmailHistoryModel {
		return $this->where('id', ...$data);
	}

	public function whereStructure(...$data): ProofEmailHistoryModel {
		return $this->where('structure', ...$data);
	}

	public function whereProofAddress(...$data): ProofEmailHistoryModel {
		return $this->where('proofAddress', ...$data);
	}

	public function whereRecipient(...$data): ProofEmailHistoryModel {
		return $this->where('recipient', ...$data);
	}

	public function whereFromEmail(...$data): ProofEmailHistoryModel {
		return $this->where('fromEmail', ...$data);
	}

	public function whereSpamScore(...$data): ProofEmailHistoryModel {
		return $this->where('spamScore', ...$data);
	}

	public function whereReason(...$data): ProofEmailHistoryModel {
		return $this->where('reason', ...$data);
	}

	public function whereMessageKey(...$data): ProofEmailHistoryModel {
		return $this->where('messageKey', ...$data);
	}

	public function whereCreatedAt(...$data): ProofEmailHistoryModel {
		return $this->where('createdAt', ...$data);
	}


}


abstract class ProofEmailHistoryCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ProofEmailHistory {

		$e = new ProofEmailHistory();

		if(empty($id)) {
			ProofEmailHistory::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ProofEmailHistory::getSelection();
		}

		if(ProofEmailHistory::model()
			->select($properties)
			->whereId($id)
			->get($e) === FALSE) {
				$e->setGhost($id);
		}

		return $e;

	}

	public static function getByIds(mixed $ids, array $properties = [], mixed $sort = NULL, mixed $index = NULL): \Collection {

		if(empty($ids)) {
			return new \Collection();
		}

		if($properties === []) {
			$properties = ProofEmailHistory::getSelection();
		}

		if($sort !== NULL) {
			ProofEmailHistory::model()->sort($sort);
		}

		return ProofEmailHistory::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): ProofEmailHistory {

		return new ProofEmailHistory($properties);

	}

	public static function create(ProofEmailHistory $e): void {

		ProofEmailHistory::model()->insert($e);

	}

	public static function update(ProofEmailHistory $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ProofEmailHistory::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ProofEmailHistory $e, array $properties): void {

		self::$affected = ProofEmailHistory::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ProofEmailHistory $e): void {

		$e->expects(['id']);

		self::$affected = ProofEmailHistory::model()->delete($e);

	}

}


class ProofEmailHistoryPage extends \ModulePage {

	protected string $module = 'company\ProofEmailHistory';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProofEmailHistoryLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProofEmailHistoryLib::getPropertiesUpdate()
		);
	}

}
?>