import type { PersonSearchQuery } from '../../api/types'
import {
    NAME_SEARCH_MINIMUM_LENGTH,
    normaliseNameSearch,
} from '../listingModels'

export {
    NAME_SEARCH_DEBOUNCE_MS,
    NAME_SEARCH_MINIMUM_LENGTH,
    applyFieldErrors,
    debounce,
    hasTooShortNameSearch,
    isApiValidationError,
    paginationFromHeaders,
    resetPageOnFilterChange,
    shouldLoadUsers,
} from '../listingModels'

export const rankDateFields = [
    { key: 'rankStartedOn', label: 'spa.person_rank.started' },
    { key: 'rankFinishedOn', label: 'spa.person_rank.finished' },
    { key: 'rankActivatedOn', label: 'spa.person_rank.activated' },
] as const

export function personQuery(filters: PersonSearchQuery): PersonSearchQuery {
    const query: PersonSearchQuery = {}
    const name = normaliseNameSearch(filters.name ?? '')

    if (name.length >= NAME_SEARCH_MINIMUM_LENGTH) query.name = name
    if (filters.clubId !== undefined) query.clubId = filters.clubId
    if (filters.rankId !== undefined) query.rankId = filters.rankId
    if (filters.birthYear !== undefined) query.birthYear = filters.birthYear
    for (const { key } of rankDateFields) {
        const from = `${key}From` as const
        const to = `${key}To` as const
        if (filters[from] && filters[to]) {
            query[from] = filters[from]
            query[to] = filters[to]
        }
    }
    if (filters.page !== undefined) query.page = filters.page
    if (filters.perPage !== undefined) query.perPage = filters.perPage

    return query
}

export function birthYearOptions(
    currentYear = new Date().getFullYear(),
): number[] {
    return Array.from(
        { length: currentYear - 1920 + 1 },
        (_, index) => currentYear - index,
    )
}
