<script setup lang="ts">
import { computed, ref } from 'vue'
import DatePicker from 'primevue/datepicker'
import { formatDate, parseDate } from './dateFilterModels'

const props = defineProps<{
    inputId: string
    label: string
    from?: string
    to?: string
    error?: string
}>()
const emit = defineEmits<{
    change: [range: [string, string] | null]
}>()

const draftStart = ref<Date | null>(null)
const selection = computed(() => {
    if (draftStart.value) return [draftStart.value, null]
    if (!props.from || !props.to) return null
    return [parseDate(props.from), parseDate(props.to)]
})

function onInput(value: Date | (Date | null)[] | null | undefined): void {
    if (!Array.isArray(value) || !value[0]) {
        draftStart.value = null
        if (props.from || props.to) emit('change', null)
        return
    }

    const [start, end] = value
    if (!end) {
        draftStart.value = start
        return
    }

    draftStart.value = null
    emit('change', [formatDate(start), formatDate(end)])
}
</script>

<template>
    <div class="filter-field">
        <label :for="inputId">{{ label }}</label>
        <DatePicker
            :input-id="inputId"
            :model-value="selection"
            selection-mode="range"
            date-format="yy-mm-dd"
            placeholder="YYYY-MM-DD – YYYY-MM-DD"
            :manual-input="false"
            :invalid="Boolean(error)"
            hide-on-range-selection
            show-clear
            show-icon
            @update:model-value="onInput"
            @hide="draftStart = null"
        />
        <small v-if="error" class="field-error">{{ error }}</small>
    </div>
</template>
