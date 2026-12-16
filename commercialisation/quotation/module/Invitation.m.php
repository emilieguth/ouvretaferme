<?php
namespace quotation;

abstract class InvitationElement extends \Element {

	use \FilterElement;

	private static ?InvitationModel $model = NULL;

	public static function getSelection(): array {
		return Invitation::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): InvitationModel {
		if(self::$model === NULL) {
			self::$model = new InvitationModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Invitation::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class InvitationModel extends \ModuleModel {

	protected string $module = 'quotation\Invitation';
	protected string $package = 'quotation';
	protected string $table = 'quotationInvitation';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'email' => ['email', 'cast' => 'string'],
			'token' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'respondedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'email', 'token', 'respondedAt', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['community', 'createdAt']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['token']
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

	public function select(...$fields): InvitationModel {
		return parent::select(...$fields);
	}

	public function where(...$data): InvitationModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): InvitationModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): InvitationModel {
		return $this->where('community', ...$data);
	}

	public function whereEmail(...$data): InvitationModel {
		return $this->where('email', ...$data);
	}

	public function whereToken(...$data): InvitationModel {
		return $this->where('token', ...$data);
	}

	public function whereRespondedAt(...$data): InvitationModel {
		return $this->where('respondedAt', ...$data);
	}

	public function whereCreatedAt(...$data): InvitationModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): InvitationModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class InvitationCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Invitation {

		$e = new Invitation();

		if(empty($id)) {
			Invitation::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Invitation::getSelection();
		}

		if(Invitation::model()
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
			$properties = Invitation::getSelection();
		}

		if($sort !== NULL) {
			Invitation::model()->sort($sort);
		}

		return Invitation::model()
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

	public static function getNewElement(array $properties = []): Invitation {

		return new Invitation($properties);

	}

	public static function create(Invitation $e): void {

		Invitation::model()->insert($e);

	}

	public static function update(Invitation $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Invitation::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Invitation $e, array $properties): void {

		self::$affected = Invitation::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Invitation $e): void {

		$e->expects(['id']);

		self::$affected = Invitation::model()->delete($e);

	}

}


class InvitationPage extends \ModulePage {

	protected string $module = 'quotation\Invitation';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? InvitationLib::getPropertiesCreate(),
		   $propertiesUpdate ?? InvitationLib::getPropertiesUpdate()
		);
	}

}
?>