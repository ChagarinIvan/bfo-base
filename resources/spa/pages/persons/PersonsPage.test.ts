// @vitest-environment happy-dom

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PrimeVue from 'primevue/config'
import DatePicker from 'primevue/datepicker'
import DateRangeFilter from '../../components/DateRangeFilter.vue'
import SlicePaginator from '../../components/SlicePaginator.vue'
import PersonsPage from './PersonsPage.vue'

const { exportPersonRanks, getClubOptions, getPersons, getRanks, getUsers } =
    vi.hoisted(() => ({
        exportPersonRanks: vi.fn(),
        getClubOptions: vi.fn(),
        getPersons: vi.fn(),
        getRanks: vi.fn(),
        getUsers: vi.fn(),
    }))

vi.mock('../../api/clubs', () => ({ getClubOptions }))
vi.mock('../../api/persons', () => ({ getPersons, exportPersonRanks }))
vi.mock('../../api/ranks', () => ({ getRanks }))
vi.mock('../../api/users', () => ({ getUsers }))
vi.mock('../../stores/auth', () => ({
    useAuthStore: () => ({ isAuthenticated: true }),
}))

describe('persons page', () => {
    beforeEach(() => {
        vi.resetAllMocks()
    })

    it('loads the shared list with filters and exposes the legacy create action', async () => {
        getClubOptions.mockResolvedValue([{ id: '7', name: 'Клуб' }])
        getRanks.mockResolvedValue([{ id: 6, label: 'I' }])
        getUsers.mockResolvedValue([])
        getPersons.mockResolvedValue({
            data: [
                {
                    id: '7',
                    lastname: 'Іваноў',
                    firstname: 'Ян',
                    birthday: '2001-06-04',
                    rankId: 6,
                    clubId: '7',
                },
            ],
            headers: {},
        })

        const wrapper = mount(PersonsPage, {
            global: {
                stubs: {
                    Button: true,
                    Card: { template: '<div><slot name="content" /></div>' },
                    InputText: true,
                    Message: true,
                    Paginator: true,
                    PersonTable: true,
                    RouterLink: {
                        props: ['to'],
                        template: '<a :href="to"><slot /></a>',
                    },
                    Select: true,
                    Toolbar: { template: '<div><slot name="end" /></div>' },
                },
            },
        })
        await flushPromises()

        expect(getPersons).toHaveBeenCalledWith({
            page: 1,
            perPage: 20,
        })
        expect(wrapper.find('a[href="/app/persons/create"]').exists()).toBe(
            true,
        )
    })

    it('retries the complete initialization when loading options fails', async () => {
        getClubOptions
            .mockRejectedValueOnce(new Error('options unavailable'))
            .mockResolvedValue([{ id: '7', name: 'Клуб' }])
        getRanks.mockResolvedValue([{ id: 6, label: 'I' }])
        getUsers.mockResolvedValue([])
        getPersons.mockResolvedValue({ data: [], headers: {} })

        const wrapper = mount(PersonsPage, {
            global: {
                stubs: {
                    Button: {
                        props: ['label'],
                        template: '<button type="button">{{ label }}</button>',
                    },
                    Card: { template: '<div><slot name="content" /></div>' },
                    InputText: true,
                    Message: { template: '<div><slot /></div>' },
                    Paginator: true,
                    PersonTable: true,
                    RouterLink: {
                        props: ['to'],
                        template: '<a :href="to"><slot /></a>',
                    },
                    Select: true,
                    Toolbar: { template: '<div><slot name="end" /></div>' },
                },
            },
        })
        await flushPromises()

        expect(getPersons).not.toHaveBeenCalled()
        const initialClubOptionsCalls = getClubOptions.mock.calls.length
        const initialRankCalls = getRanks.mock.calls.length
        const retryButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Паўтарыць')
        expect(retryButton).toBeDefined()

        await retryButton?.trigger('click')
        await flushPromises()

        expect(getClubOptions.mock.calls.length).toBe(
            initialClubOptionsCalls + 1,
        )
        expect(getRanks.mock.calls.length).toBe(initialRankCalls + 1)
        expect(getPersons).toHaveBeenCalledOnce()
    })

    it('filters by rank dates, resets pagination and exports the remaining filters', async () => {
        getClubOptions.mockResolvedValue([])
        getRanks.mockResolvedValue([{ id: 6, label: 'I' }])
        getUsers.mockResolvedValue([])
        getPersons.mockResolvedValue({ data: [], headers: {} })
        exportPersonRanks.mockResolvedValue({ data: new Blob(['csv']) })
        Object.defineProperty(URL, 'createObjectURL', {
            configurable: true,
            value: vi.fn(() => 'blob:ranks'),
        })
        Object.defineProperty(URL, 'revokeObjectURL', {
            configurable: true,
            value: vi.fn(),
        })
        const click = vi
            .spyOn(HTMLAnchorElement.prototype, 'click')
            .mockImplementation(() => undefined)

        const wrapper = mount(PersonsPage, {
            global: {
                plugins: [PrimeVue],
                stubs: {
                    Button: {
                        props: ['label'],
                        template: '<button type="button">{{ label }}</button>',
                    },
                    PersonTable: {
                        template: '<div><slot name="filters" /></div>',
                    },
                    Select: true,
                    ClubSelect: true,
                    InputText: true,
                    SlicePaginator: true,
                    Paginator: true,
                    RouterLink: { template: '<span><slot /></span>' },
                    Toolbar: { template: '<div><slot name="end" /></div>' },
                },
            },
        })
        await flushPromises()
        const dates = wrapper.findAllComponents(DateRangeFilter)
        expect(dates.map((item) => item.props('label'))).toEqual([
            'Дата пачатку',
            'Дата заканчэння',
            'Дата актывацыі',
        ])
        const [start, finish, activation] =
            wrapper.findAllComponents(DatePicker)
        expect(start.props('selectionMode')).toBe('range')
        const january = new Date(2026, 0, 1)
        start.vm.$emit('update:modelValue', [january, null])
        await flushPromises()
        expect(getPersons).toHaveBeenCalledOnce()
        start.vm.$emit('update:modelValue', [january, january])
        finish.vm.$emit('update:modelValue', [
            new Date(2027, 11, 1),
            new Date(2027, 11, 31),
        ])
        activation.vm.$emit('update:modelValue', [
            new Date(2026, 0, 15),
            new Date(2026, 1, 1),
        ])
        await flushPromises()
        const calls = getPersons.mock.calls.length
        start.vm.$emit('update:modelValue', [new Date(2026, 2, 1), null])
        await flushPromises()
        start.vm.$emit('hide')
        await flushPromises()
        expect(getPersons).toHaveBeenCalledTimes(calls)
        expect(start.props('modelValue')).toEqual([january, january])
        wrapper
            .getComponent(SlicePaginator)
            .vm.$emit('page', { first: 20, page: 1, rows: 20 })
        await flushPromises()
        const remaining = {
            rankStartedOnFrom: '2026-01-01',
            rankStartedOnTo: '2026-01-01',
            rankActivatedOnFrom: '2026-01-15',
            rankActivatedOnTo: '2026-02-01',
        }
        expect(getPersons).toHaveBeenLastCalledWith({
            ...remaining,
            rankFinishedOnFrom: '2027-12-01',
            rankFinishedOnTo: '2027-12-31',
            page: 2,
            perPage: 20,
        })
        finish.vm.$emit('update:modelValue', null)
        await flushPromises()
        expect(getPersons).toHaveBeenLastCalledWith({
            ...remaining,
            page: 1,
            perPage: 20,
        })
        const exportButton = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Экспарт')
        expect(exportButton).toBeDefined()
        await exportButton?.trigger('click')
        await flushPromises()

        expect(exportPersonRanks).toHaveBeenCalledWith(remaining)
        expect(click).toHaveBeenCalledOnce()
        click.mockRestore()
    })
})
