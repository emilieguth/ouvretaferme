<?php
namespace account;

abstract class AncillaryMoveElement extends \Element {

	use \FilterElement;

	private static ?AncillaryMoveModel $model = NULL;

	const DONE = 'done';
	const CANCELLED = 'cancelled';

	public static function getSelection(): array {
		return AncillaryMove::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): AncillaryMoveModel {
		if(self::$model === NULL) {
			self::$model = new AncillaryMoveModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('AncillaryMove::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class AncillaryMoveModel extends \ModuleModel {

	protected string $module = 'account\AncillaryMove';
	protected string $package = 'account';
	protected string $table = 'accountAncillaryMove';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'account' => ['element32', 'account\Account', 'cast' => 'element'],
			'parentClass' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'operations' => ['json', 'cast' => 'array'],
			'cashes' => ['json', 'cast' => 'array'],
			'products' => ['json', 'cast' => 'array'],
			'status' => ['enum', [\account\AncillaryMove::DONE, \account\AncillaryMove::CANCELLED], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
			'cancelledAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'cancelledBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'account', 'parentClass', 'operations', 'cashes', 'products', 'status', 'createdAt', 'createdBy', 'cancelledAt', 'cancelledBy'
		]);

		$this->propertiesToModule += [
			'account' => 'account\Account',
			'createdBy' => 'user\User',
			'cancelledBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['account', 'status']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'operations' :
				return [];

			case 'cashes' :
				return [];

			case 'products' :
				return [];

			case 'status' :
				return AncillaryMove::DONE;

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

			case 'operations' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'cashes' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'products' :
				return $value === NULL ? NULL : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function decode(string $property, $value) {

		switch($property) {

			case 'operations' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'cashes' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			case 'products' :
				return $value === NULL ? NULL : json_decode($value, TRUE);

			default :
				return parent::decode($property, $value);

		}

	}

	public function select(...$fields): AncillaryMoveModel {
		return parent::select(...$fields);
	}

	public function where(...$data): AncillaryMoveModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): AncillaryMoveModel {
		return $this->where('id', ...$data);
	}

	public function whereAccount(...$data): AncillaryMoveModel {
		return $this->where('account', ...$data);
	}

	public function whereParentClass(...$data): AncillaryMoveModel {
		return $this->where('parentClass', ...$data);
	}

	public function whereOperations(...$data): AncillaryMoveModel {
		return $this->where('operations', ...$data);
	}

	public function whereCashes(...$data): AncillaryMoveModel {
		return $this->where('cashes', ...$data);
	}

	public function whereProducts(...$data): AncillaryMoveModel {
		return $this->where('products', ...$data);
	}

	public function whereStatus(...$data): AncillaryMoveModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): AncillaryMoveModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): AncillaryMoveModel {
		return $this->where('createdBy', ...$data);
	}

	public function whereCancelledAt(...$data): AncillaryMoveModel {
		return $this->where('cancelledAt', ...$data);
	}

	public function whereCancelledBy(...$data): AncillaryMoveModel {
		return $this->where('cancelledBy', ...$data);
	}


}


abstract class AncillaryMoveCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): AncillaryMove {

		$e = new AncillaryMove();

		if(empty($id)) {
			AncillaryMove::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = AncillaryMove::getSelection();
		}

		if(AncillaryMove::model()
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
			$properties = AncillaryMove::getSelection();
		}

		if($sort !== NULL) {
			AncillaryMove::model()->sort($sort);
		}

		return AncillaryMove::model()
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

	public static function getNewElement(array $properties = []): AncillaryMove {

		return new AncillaryMove($properties);

	}

	public static function create(AncillaryMove $e): void {

		AncillaryMove::model()->insert($e);

	}

	public static function update(AncillaryMove $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = AncillaryMove::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, AncillaryMove $e, array $properties): void {

		self::$affected = AncillaryMove::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(AncillaryMove $e): void {

		$e->expects(['id']);

		self::$affected = AncillaryMove::model()->delete($e);

	}

}


class AncillaryMovePage extends \ModulePage {

	protected string $module = 'account\AncillaryMove';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? AncillaryMoveLib::getPropertiesCreate(),
		   $propertiesUpdate ?? AncillaryMoveLib::getPropertiesUpdate()
		);
	}

}
?>