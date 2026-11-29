<?php

namespace Otus\Autoservice\Model;

use Bitrix\Crm\ContactTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\EntityError;
use Bitrix\Main\ORM\Event;
use Bitrix\Main\ORM\EventResult;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Query\Join;
use Bitrix\Main\Type\DateTime;
use Otus\Autoservice\Validation\CarValidator;

/**
 * D7 ORM-модель таблицы автомобилей клиентов «Гараж».
 */
class CarTable extends DataManager
{
    /**
     * Возвращает имя физической таблицы в базе данных.
     *
     * @return string
     */
    public static function getTableName(): string
    {
        return 'b_otus_autoservice_car';
    }

    /**
     * Возвращает карту полей и связей сущности автомобиля.
     *
     * @return array<int, mixed>
     */
    public static function getMap(): array
    {
        return array(
            (new IntegerField('ID'))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            (new IntegerField('CONTACT_ID'))
                ->configureRequired(true),

            (new Reference(
                'CONTACT',
                ContactTable::class,
                Join::on('this.CONTACT_ID', 'ref.ID')
            )),

            (new IntegerField('BRAND_ID'))
                ->configureRequired(true),

            (new Reference(
                'BRAND',
                ElementTable::class,
                Join::on('this.BRAND_ID', 'ref.ID')
            )),

            (new IntegerField('MODEL_ID'))
                ->configureRequired(true),

            (new Reference(
                'MODEL',
                ElementTable::class,
                Join::on('this.MODEL_ID', 'ref.ID')
            )),

            (new IntegerField('COLOR_ID'))
                ->configureRequired(true),

            (new Reference(
                'COLOR',
                ElementTable::class,
                Join::on('this.COLOR_ID', 'ref.ID')
            )),

            (new IntegerField('YEAR'))
                ->configureRequired(true),

            (new StringField('LICENSE_PLATE'))
                ->configureRequired(true)
                ->configureUnique(true)
                ->configureSize(15),

            (new IntegerField('MILEAGE'))
                ->configureRequired(true)
                ->configureDefaultValue(0),

            (new StringField('VIN'))
                ->configureNullable(true)
                ->configureSize(17),

            (new DatetimeField('DATE_CREATE'))
                ->configureRequired(true)
                ->configureDefaultValue(static function (): DateTime {
                    return new DateTime();
                }),
        );
    }

    /**
     * Нормализует и валидирует данные перед добавлением нового автомобиля.
     *
     * @param Event $event Событие ORM.
     * @return EventResult
     */
    public static function onBeforeAdd(Event $event): EventResult
    {
        $result = new EventResult();
        $fields = $event->getParameter('fields');
        $normalized = CarValidator::normalizeFields($fields);
        $result->modifyFields($normalized);

        $validation = CarValidator::validate($normalized, null);
        if (!$validation->isSuccess()) {
            foreach ($validation->getErrors() as $error) {
                $result->addError(new EntityError($error->getMessage()));
            }
        }

        return $result;
    }

    /**
     * Нормализует и валидирует данные перед обновлением автомобиля.
     *
     * @param Event $event Событие ORM.
     * @return EventResult
     */
    public static function onBeforeUpdate(Event $event): EventResult
    {
        $result = new EventResult();
        $primary = $event->getParameter('primary');
        $carId = is_array($primary) ? (int)($primary['ID'] ?? 0) : (int)$primary;

        $fields = $event->getParameter('fields');
        $normalized = CarValidator::normalizeFields($fields);
        $result->modifyFields($normalized);

        $validation = CarValidator::validate($normalized, $carId);
        if (!$validation->isSuccess()) {
            foreach ($validation->getErrors() as $error) {
                $result->addError(new EntityError($error->getMessage()));
            }
        }

        return $result;
    }
}
