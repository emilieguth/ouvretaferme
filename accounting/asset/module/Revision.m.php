<?php
namespace asset;

abstract class RevisionElement extends \Element {

	use \FilterElement;

	private static ?RevisionModel $model = NULL;

	const DURATION = 'duration';
	const VALUE = 'value';
	const RESIDUAL_VALUE = 'residual-value';
	const DEPRECIATION = 'depreciation';

	public static function getSelection(): array {
		return Revision::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): RevisionModel {
		if(self::$model === NULL) {
			self::$model = new RevisionModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Revision::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class RevisionModel extends \ModuleModel {

	protected string $module = 'asset\Revision';
	protected string $package = 'asset';
	protected string $table = 'assetRevision';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'asset' => ['element32', 'asset\Asset', 'cast' => 'element'],
			'type' => ['enum', [\asset\Revision::DURATION, \asset\Revision::VALUE, \asset\Revision::RESIDUAL_VALUE, \asset\Revision::DEPRECIATION], 'cast' => 'enum'],
			'date' => ['date', 'cast' => 'string'],
			'financialYear' => ['element32', 'financialYear\FinancialYear', 'cast' => 'element'],
			'depreciation' => ['element32', 'asset\Depreciation', 'null' => TRUE, 'cast' => 'element'],
			'amortizableBase' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99, 'cast' => 'float'],
			'durationOld' => ['int16', 'null' => TRUE, 'cast' => 'int'],
			'durationNew' => ['int16', 'null' => TRUE, 'cast' => 'int'],
			'reason' => ['text8', 'min' => 1, 'max' => 255, 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'asset', 'type', 'date', 'financialYear', 'depreciation', 'amortizableBase', 'durationOld', 'durationNew', 'reason', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'asset' => 'asset\Asset',
			'financialYear' => 'financialYear\FinancialYear',
			'depreciation' => 'asset\Depreciation',
			'createdBy' => 'user\User',
		];

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['asset', 'type', 'date']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'date' :
				return new \Sql('CURDATE()');

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): RevisionModel {
		return parent::select(...$fields);
	}

	public function where(...$data): RevisionModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): RevisionModel {
		return $this->where('id', ...$data);
	}

	public function whereAsset(...$data): RevisionModel {
		return $this->where('asset', ...$data);
	}

	public function whereType(...$data): RevisionModel {
		return $this->where('type', ...$data);
	}

	public function whereDate(...$data): RevisionModel {
		return $this->where('date', ...$data);
	}

	public function whereFinancialYear(...$data): RevisionModel {
		return $this->where('financialYear', ...$data);
	}

	public function whereDepreciation(...$data): RevisionModel {
		return $this->where('depreciation', ...$data);
	}

	public function whereAmortizableBase(...$data): RevisionModel {
		return $this->where('amortizableBase', ...$data);
	}

	public function whereDurationOld(...$data): RevisionModel {
		return $this->where('durationOld', ...$data);
	}

	public function whereDurationNew(...$data): RevisionModel {
		return $this->where('durationNew', ...$data);
	}

	public function whereReason(...$data): RevisionModel {
		return $this->where('reason', ...$data);
	}

	public function whereCreatedAt(...$data): RevisionModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): RevisionModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class RevisionCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Revision {

		$e = new Revision();

		if(empty($id)) {
			Revision::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Revision::getSelection();
		}

		if(Revision::model()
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
			$properties = Revision::getSelection();
		}

		if($sort !== NULL) {
			Revision::model()->sort($sort);
		}

		return Revision::model()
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

	public static function getNewElement(array $properties = []): Revision {

		return new Revision($properties);

	}

	public static function create(Revision $e): void {

		Revision::model()->insert($e);

	}

	public static function update(Revision $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Revision::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Revision $e, array $properties): void {

		self::$affected = Revision::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Revision $e): void {

		$e->expects(['id']);

		self::$affected = Revision::model()->delete($e);

	}

}


class RevisionPage extends \ModulePage {

	protected string $module = 'asset\Revision';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? RevisionLib::getPropertiesCreate(),
		   $propertiesUpdate ?? RevisionLib::getPropertiesUpdate()
		);
	}

}
?>