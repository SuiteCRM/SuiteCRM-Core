/**
 * SuiteCRM is a customer relationship management program developed by SuiteCRM Ltd.
 * Copyright (C) 2026 SuiteCRM Ltd.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUITECRM, SUITECRM DISCLAIMS THE
 * WARRANTY OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License
 * version 3, these Appropriate Legal Notices must retain the display of the
 * "Supercharged by SuiteCRM" logo. If the display of the logos is not reasonably
 * feasible for technical reasons, the Appropriate Legal Notices must display
 * the words "Supercharged by SuiteCRM".
 */

import {DataTypeSeriesMapper} from './data-type.series-mapper';
import {DataItem} from '../../../../../common/containers/chart/chart.model';
import {CurrencyFormatter} from '../../../../formatters/currency/currency-formatter.service';
import {DataTypeFormatter} from '../../../../formatters/data-type.formatter.service';
import {NumberFormatter} from '../../../../formatters/number/number-formatter.service';
import {FormControlUtils} from '../../../../record/field/form-control.utils';
import {DataTypeUnitConverter} from '../../../../unit-converters/data-type.unit-converter.service';
import {UserPreferenceStore} from '../../../../../store/user-preference/user-preference.store';

describe('DataTypeSeriesMapper', () => {

    const buildMapper = (groupSymbol: string, decimalSymbol: string): DataTypeSeriesMapper => {
        const userPreferences = {
            // eslint-disable-next-line camelcase, @typescript-eslint/naming-convention
            num_grp_sep: groupSymbol,
            // eslint-disable-next-line camelcase, @typescript-eslint/naming-convention
            dec_sep: decimalSymbol,
            currency: {iso4217: 'EUR', name: 'Euro', symbol: '€'}
        };
        const preferences = {
            getUserPreference: (key: string): any => userPreferences[key] ?? null
        } as UserPreferenceStore;
        const numberFormatter = new NumberFormatter(preferences, new FormControlUtils(), 'en-US');
        const currencyFormatter = new CurrencyFormatter(preferences, null, numberFormatter, 'en-US');
        const formatter = new DataTypeFormatter(currencyFormatter, numberFormatter, null, null, null);
        const converter = new DataTypeUnitConverter({
            toUserFormat: (value: string): string => value,
            toInternalFormat: (value: string): string => value
        } as any);

        return new DataTypeSeriesMapper(converter, formatter);
    };

    const mapValue = (mapper: DataTypeSeriesMapper, value: any, dataType = 'currency'): any => {
        const item = {name: 'item', value} as DataItem;
        mapper.visit(item, {dataType});
        return item.value;
    };

    [[',', '.'], ['.', ','], [' ', ','], ['\'', '.']].forEach(([groupSymbol, decimalSymbol]) => {
        it(`should keep database values when separators are "${groupSymbol}" and "${decimalSymbol}"`, () => {
            const mapper = buildMapper(groupSymbol, decimalSymbol);

            expect(mapValue(mapper, '30000000.000000')).toEqual('30000000');
            expect(mapValue(mapper, '1234.500000')).toEqual('1234.5');
            expect(mapValue(mapper, '-1234.500000')).toEqual('-1234.5');
            expect(mapValue(mapper, '1234.500000', 'float')).toEqual('1234.5');
            expect(mapValue(mapper, '0')).toEqual('0');
            expect(mapValue(mapper, 1234.5)).toEqual('1234.5');
        });
    });

    it('should convert values that are in user format', () => {
        expect(mapValue(buildMapper('.', ','), '1.234,56')).toEqual('1234.56');
        expect(mapValue(buildMapper(',', '.'), '1,234.56')).toEqual('1234.56');
    });

    it('should not change values that are not numbers', () => {
        const mapper = buildMapper('.', ',');

        expect(mapValue(mapper, '')).toEqual('');
        expect(mapValue(mapper, 'n/a')).toEqual('n/a');
    });
});
