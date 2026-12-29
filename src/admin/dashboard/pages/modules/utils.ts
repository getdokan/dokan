import getSettings from '../../settings/getSettings';
import type { DokanModule } from './index';

/**
 * Get the number of Dokan Pro modules from the module list shipped with Lite.
 *
 * Use this wherever the total is displayed, so every screen shows the same number.
 *
 * @since DOKAN_SINCE
 *
 * @return {number} Total number of Pro modules.
 */
export const getProModulesCount = (): number =>
    getSettings( 'pro-modules' )?.modules?.length ?? 0;

/**
 * Filter modules by the selected categories and a title search.
 *
 * Selecting every category is the same as selecting none: all modules are
 * listed, including the ones that have no category.
 *
 * @since DOKAN_SINCE
 *
 * @param {DokanModule[]} modules    Modules to filter.
 * @param {string[]}      categories Selected categories.
 * @param {string}        search     Title search term.
 *
 * @return {DokanModule[]} Matching modules.
 */
export const filterModules = (
    modules: DokanModule[],
    categories: string[],
    search: string
): DokanModule[] => {
    const isEveryCategorySelected = modules.every( ( module ) =>
        module.tags.every( ( tag ) => categories.includes( tag ) )
    );
    const showAllCategories =
        categories.length === 0 || isEveryCategorySelected;
    const searchTerm = search.toLowerCase();

    return modules.filter(
        ( module ) =>
            ( showAllCategories ||
                module.tags.some( ( tag ) => categories.includes( tag ) ) ) &&
            module.title.toLowerCase().includes( searchTerm )
    );
};
