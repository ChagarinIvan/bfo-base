<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import Button from 'primevue/button'
import Message from 'primevue/message'
import type { PageState } from 'primevue/paginator'
import Toolbar from 'primevue/toolbar'
import { getClubOptions } from '../../api/clubs'
import { exportPersonRanks, getPersons } from '../../api/persons'
import { getRanks, type RankOption } from '../../api/ranks'
import { getUsers } from '../../api/users'
import type {
    ClubOption,
    PaginationHeaders,
    Person,
    PersonSearchQuery,
    User,
} from '../../api/types'
import DateRangeFilter from '../../components/DateRangeFilter.vue'
import PersonFilters from '../../components/PersonFilters.vue'
import PersonTable from '../../components/PersonTable.vue'
import SlicePaginator from '../../components/SlicePaginator.vue'
import { t } from '../../i18n'
import { useAuthStore } from '../../stores/auth'
import {
    applyFieldErrors,
    debounce,
    hasTooShortNameSearch,
    isApiValidationError,
    paginationFromHeaders,
    personQuery,
    rankDateFields,
    resetPageOnFilterChange,
    shouldLoadUsers,
} from './personsModels'

const persons = ref<Person[]>([])
const users = ref<User[]>([])
const clubs = ref<ClubOption[]>([])
const ranks = ref<RankOption[]>([])
const name = ref('')
const clubId = ref('')
const rankId = ref<number | null>(null)
const birthYear = ref<number | null>(null)
const rankDates = reactive<PersonSearchQuery>({})
const pagination = ref<PaginationHeaders>({
    currentPage: 1,
    perPage: 20,
    hasNext: false,
})
const loading = ref(false)
const exportLoading = ref(false)
const error = ref('')
const fieldErrors = reactive<Record<string, string>>({})
const auth = useAuthStore()
let latestRequest = 0

const rankLabels = computed(() =>
    Object.fromEntries(ranks.value.map((rank) => [rank.id, rank.label])),
)

const debouncedNameSearch = debounce(() => {
    void load(resetPageOnFilterChange(pagination.value.currentPage))
})

function clearNameError(): void {
    delete fieldErrors.name
}

function onNameChange(value: string | undefined): void {
    name.value = value ?? ''
    clearNameError()
    if (!name.value.trim()) {
        debouncedNameSearch.cancel()
        void load(resetPageOnFilterChange(pagination.value.currentPage))
        return
    }
    if (hasTooShortNameSearch(name.value)) {
        debouncedNameSearch.cancel()
        return
    }
    debouncedNameSearch()
}

function onRankDateChange(
    key: (typeof rankDateFields)[number]['key'],
    range: [string, string] | null,
): void {
    rankDates[`${key}From`] = range?.[0]
    rankDates[`${key}To`] = range?.[1]
    delete fieldErrors[`${key}From`]
    delete fieldErrors[`${key}To`]
    onFilterChange()
}

function onFilterChange(): void {
    void load(resetPageOnFilterChange(pagination.value.currentPage))
}

async function onPage(event: PageState): Promise<void> {
    await load(event.page + 1, event.rows)
}

const filters = computed(() =>
    personQuery({
        name: name.value,
        clubId: clubId.value ? Number(clubId.value) : undefined,
        rankId: rankId.value ?? undefined,
        birthYear: birthYear.value ?? undefined,
        ...rankDates,
    }),
)

async function downloadRanks(): Promise<void> {
    if (exportLoading.value) return
    exportLoading.value = true
    error.value = ''
    try {
        const response = await exportPersonRanks(filters.value)
        const url = URL.createObjectURL(response.data)
        const link = document.createElement('a')
        link.href = url
        link.download = 'persons-ranks.csv'
        document.body.append(link)
        link.click()
        link.remove()
        URL.revokeObjectURL(url)
    } catch {
        error.value = t('spa.person.export_error')
    } finally {
        exportLoading.value = false
    }
}

async function load(
    page = 1,
    perPage = pagination.value.perPage,
): Promise<void> {
    const requestId = ++latestRequest
    loading.value = true
    error.value = ''

    try {
        const response = await getPersons({ ...filters.value, page, perPage })
        if (requestId !== latestRequest) return
        persons.value = response.data
        pagination.value = paginationFromHeaders(response.headers)

        if (shouldLoadUsers(auth.isAuthenticated, users.value.length)) {
            const loadedUsers = await getUsers()
            if (requestId === latestRequest) users.value = loadedUsers
        }
    } catch (exception: unknown) {
        if (requestId !== latestRequest) return
        if (isApiValidationError(exception)) {
            applyFieldErrors(exception.response.data.errors, fieldErrors)
            return
        }
        error.value = t('spa.person.error')
    } finally {
        if (requestId === latestRequest) loading.value = false
    }
}

async function initialize(): Promise<void> {
    try {
        const [loadedClubs, loadedRanks] = await Promise.all([
            getClubOptions(),
            getRanks(),
        ])
        clubs.value = loadedClubs
        ranks.value = loadedRanks
        await load()
    } catch {
        error.value = t('spa.person.error')
    }
}

onMounted(() => void initialize())
onBeforeUnmount(() => debouncedNameSearch.cancel())
</script>

<template>
    <Toolbar class="page-toolbar">
        <template #start>
            <h1 class="page-title">{{ t('spa.nav.persons') }}</h1>
        </template>
        <template #end>
            <Button
                v-if="auth.isAuthenticated"
                type="button"
                class="persons-export-button"
                :label="t('spa.person.export')"
                icon="pi pi-download"
                severity="info"
                :disabled="exportLoading"
                :loading="exportLoading"
                @click="downloadRanks"
            />
            <RouterLink v-if="auth.isAuthenticated" to="/app/persons/create">
                <Button
                    :label="t('spa.person.create')"
                    icon="pi pi-plus"
                    severity="success"
                />
            </RouterLink>
        </template>
    </Toolbar>

    <PersonTable
        :persons="persons"
        show-rank-dates
        :users="users"
        :clubs="clubs"
        :authenticated="auth.isAuthenticated"
        :rank-labels="rankLabels"
        @deleted="load()"
    >
        <template #filters>
            <PersonFilters
                v-model:name="name"
                v-model:club-id="clubId"
                v-model:rank-id="rankId"
                v-model:birth-year="birthYear"
                :clubs="clubs"
                :ranks="ranks"
                :field-errors="fieldErrors"
                show-club
                @name-change="onNameChange"
                @filter-change="onFilterChange"
            >
                <div class="rank-date-filters">
                    <DateRangeFilter
                        v-for="{ key, label } in rankDateFields"
                        :key="key"
                        :from="rankDates[`${key}From`]"
                        :to="rankDates[`${key}To`]"
                        :input-id="`person-${key}-filter`"
                        :label="t(label)"
                        :error="
                            fieldErrors[`${key}From`] || fieldErrors[`${key}To`]
                        "
                        @change="onRankDateChange(key, $event)"
                    />
                </div>
            </PersonFilters>
        </template>
    </PersonTable>
    <Message v-if="loading" severity="info" :closable="false">{{
        t('spa.person.loading')
    }}</Message>
    <Message v-else-if="error" severity="error" :closable="false">
        {{ error }}
        <Button
            :label="t('spa.person.retry')"
            text
            @click="void initialize()"
        />
    </Message>
    <Message
        v-else-if="!persons.length"
        severity="secondary"
        :closable="false"
        >{{ t('spa.person.empty') }}</Message
    >
    <SlicePaginator
        :pagination="pagination"
        :rows-per-page-options="[10, 20, 50]"
        class="persons-paginator"
        @page="onPage"
    />
</template>

<style scoped>
.rank-date-filters {
    grid-column: 1 / -1;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr));
    gap: 0.75rem;
}
</style>
