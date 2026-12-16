<?php
namespace learning;

abstract class DateCertificateElement extends \Element {

	use \FilterElement;

	private static ?DateCertificateModel $model = NULL;

	public static function getSelection(): array {
		return DateCertificate::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): DateCertificateModel {
		if(self::$model === NULL) {
			self::$model = new DateCertificateModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('DateCertificate::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class DateCertificateModel extends \ModuleModel {

	protected string $module = 'learning\DateCertificate';
	protected string $package = 'learning';
	protected string $table = 'learningDateCertificate';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'date' => ['element32', 'learning\Date', 'cast' => 'element'],
			'page' => ['int16', 'min' => 2, 'max' => NULL, 'cast' => 'int'],
			'name' => ['text8', 'min' => 1, 'max' => 250, 'cast' => 'string'],
			'hash' => ['textFixed', 'min' => 20, 'max' => 20, 'charset' => 'ascii', 'cast' => 'string'],
			'dateEnrollment' => ['element32', 'learning\DateEnrollment', 'null' => TRUE, 'cast' => 'element'],
			'mailedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'date', 'page', 'name', 'hash', 'dateEnrollment', 'mailedAt', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'date' => 'learning\Date',
			'dateEnrollment' => 'learning\DateEnrollment',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['date'],
			['dateEnrollment']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): DateCertificateModel {
		return parent::select(...$fields);
	}

	public function where(...$data): DateCertificateModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): DateCertificateModel {
		return $this->where('id', ...$data);
	}

	public function whereDate(...$data): DateCertificateModel {
		return $this->where('date', ...$data);
	}

	public function wherePage(...$data): DateCertificateModel {
		return $this->where('page', ...$data);
	}

	public function whereName(...$data): DateCertificateModel {
		return $this->where('name', ...$data);
	}

	public function whereHash(...$data): DateCertificateModel {
		return $this->where('hash', ...$data);
	}

	public function whereDateEnrollment(...$data): DateCertificateModel {
		return $this->where('dateEnrollment', ...$data);
	}

	public function whereMailedAt(...$data): DateCertificateModel {
		return $this->where('mailedAt', ...$data);
	}

	public function whereCreatedAt(...$data): DateCertificateModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): DateCertificateModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class DateCertificateCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): DateCertificate {

		$e = new DateCertificate();

		if(empty($id)) {
			DateCertificate::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = DateCertificate::getSelection();
		}

		if(DateCertificate::model()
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
			$properties = DateCertificate::getSelection();
		}

		if($sort !== NULL) {
			DateCertificate::model()->sort($sort);
		}

		return DateCertificate::model()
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

	public static function getNewElement(array $properties = []): DateCertificate {

		return new DateCertificate($properties);

	}

	public static function create(DateCertificate $e): void {

		DateCertificate::model()->insert($e);

	}

	public static function update(DateCertificate $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = DateCertificate::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, DateCertificate $e, array $properties): void {

		self::$affected = DateCertificate::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(DateCertificate $e): void {

		$e->expects(['id']);

		self::$affected = DateCertificate::model()->delete($e);

	}

}


class DateCertificatePage extends \ModulePage {

	protected string $module = 'learning\DateCertificate';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? DateCertificateLib::getPropertiesCreate(),
		   $propertiesUpdate ?? DateCertificateLib::getPropertiesUpdate()
		);
	}

}
?>