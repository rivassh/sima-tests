<script setup>
import { computed } from 'vue'
import { openCandidate } from '@/utils/openCandidate.js'

const props = defineProps({
    candidate: { type: Object, required: true },
})

const candidate = computed(() => props.candidate || {})

const skills = computed(() => {
    const raw = candidate.value.skills
    return Array.isArray(raw) ? raw : []
})

const visibleSkills = computed(() => skills.value.slice(0, 4))
const hiddenSkillCount = computed(() => Math.max(0, skills.value.length - 4))

const displayName = computed(() => candidate.value.full_name || 'بدون نام')

const contactLine = computed(() => {
    const c = candidate.value
    if (c.email) return c.email
    if (c.phone) return c.phone
    return ''
})

const experienceLabel = computed(() => {
    const years = candidate.value.experience_years
    return years ? years + ' سال تجربه' : ''
})

function formatDate(dateStr) {
    if (!dateStr) return '—'
    try {
        return new Date(dateStr).toLocaleDateString('fa-IR', {
            year: 'numeric', month: 'short', day: 'numeric',
        })
    } catch (e) {
        return String(dateStr).split('T')[0]
    }
}
</script>

<template>
    <article class="kanban-card" @click="openCandidate(candidate.id)" tabindex="0">
        <div class="card-name">{{ displayName }}</div>

        <div v-if="contactLine" class="card-sub" dir="ltr">{{ contactLine }}</div>

        <div v-if="visibleSkills.length" class="card-skills">
            <span v-for="skill in visibleSkills" :key="skill" class="skill-badge">{{ skill }}</span>
            <span v-if="hiddenSkillCount" class="skill-badge more">+{{ hiddenSkillCount }}</span>
        </div>

        <div class="card-meta">
            <span v-if="experienceLabel" class="meta-item">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.07a2.121 2.121 0 0 1-2.12 2.13H5.87a2.12 2.12 0 0 1-2.13-2.13v-4.07m1.5-7.5h12v-1.5a1.5 1.5 0 0 0-1.5-1.5h-9a1.5 1.5 0 0 0-1.5 1.5v1.5Zm0 0h12m-9 3.75h6" />
                </svg>
                <span>{{ experienceLabel }}</span>
            </span>
            <span v-if="candidate.source" class="meta-item">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0 0c2.5-2.3 4-5.4 4-9a9 9 0 0 0-.5-3M12 21c-2.5-2.3-4-5.4-4-9a9 9 0 0 1 .5-3M3.6 9h16.8M3.6 15h16.8" />
                </svg>
                <span>{{ candidate.source }}</span>
            </span>
            <span v-if="candidate.education_level" class="meta-item">{{ candidate.education_level }}</span>
        </div>

        <div class="card-foot">
            <span class="card-date">{{ formatDate(candidate.created_at) }}</span>
        </div>
    </article>
</template>

<style scoped>
.kanban-card {
    font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
    background: var(--sima-surface);
    border: 1px solid var(--sima-border);
    border-radius: 10px;
    padding: 12px;
    box-shadow: 0 1px 2px color-mix(in srgb, var(--sima-text), transparent 96%);
    transition: box-shadow .2s, transform .2s;
    cursor: pointer;
}
.kanban-card:hover {
    box-shadow: 0 4px 12px color-mix(in srgb, var(--sima-text), transparent 92%);
    transform: translateY(-1px);
}
.card-name {
    font-weight: 600;
    color: var(--sima-text);
    font-size: 14px;
    line-height: 1.4;
}
.card-sub {
    color: var(--sima-muted);
    font-size: 12px;
    margin-top: 3px;
    word-break: break-word;
    text-align: right;
}
.card-skills {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 8px;
}
.skill-badge {
    font-size: 11px;
    padding: 2px 8px;
    background: var(--sima-brand-soft);
    color: var(--sima-brand);
    border-radius: 999px;
    font-weight: 500;
}
.skill-badge.more {
    background: color-mix(in srgb, var(--sima-surface), transparent 60%);
    color: var(--sima-muted);
}
.card-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 9px;
}
.meta-item {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    color: var(--sima-muted);
    background: color-mix(in srgb, var(--sima-surface), transparent 60%);
    padding: 2px 8px;
    border-radius: 6px;
}
.meta-item svg {
    width: 13px;
    height: 13px;
    flex: 0 0 auto;
}
.card-foot {
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px dashed var(--sima-border);
}
.card-date {
    font-size: 11px;
    color: var(--sima-muted);
}
</style>