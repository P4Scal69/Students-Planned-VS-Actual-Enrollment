<script setup>
import { ref, computed } from 'vue'
import PageHeader from '../../../components/ui/PageHeader.vue'

// Plan vs Actual comparison
const planFiles = ref([])
const actualFile = ref(null)
const planUploading = ref(false)
const actualUploading = ref(false)
const comparing = ref(false)
const planPreview = ref(null)
const actualPreview = ref(null)
const planPreviewTab = ref('plan')
const compareResults = ref(null)
const compareError = ref('')
const resultFilter = ref('all')
const sortBy = ref('id_asc')
const reporting = ref(false)

// Grade / exam results
const gradeFiles = ref([])
const gradeUploading = ref(false)
const gradePreview = ref(null)
const examFilter = ref('all')
const examSortBy = ref('id_asc')
const examLevel = ref('UG')

// Fail letters per level. UG: below C fails (+ dissertation U). PG: below B- fails (+ U). S always passes.
const FAIL_LETTERS = { UG: ['C-', 'D', 'F', 'U'], PG: ['C+', 'C', 'C-', 'D', 'F', 'U'] }
const isPass = (grade) => !FAIL_LETTERS[examLevel.value].includes((grade || '').toUpperCase())

const gradeScale = [
  { grade: 'A+', range: '90–100', points: '4.00' },
  { grade: 'A', range: '80–89', points: '4.00' },
  { grade: 'A-', range: '75–79', points: '3.67' },
  { grade: 'B+', range: '70–74', points: '3.33' },
  { grade: 'B', range: '65–69', points: '3.00' },
  { grade: 'B-', range: '60–64', points: '2.67' },
  { grade: 'C+', range: '55–59', points: '2.33' },
  { grade: 'C', range: '50–54', points: '2.00' },
  { grade: 'C-', range: '45–49', points: '1.50' },
  { grade: 'D', range: '40–44', points: '1.00' },
  { grade: 'F', range: '0–39', points: '0.00' },
]

const onGradeFiles = (e) => { gradeFiles.value = Array.from(e.target.files || []); gradePreview.value = null }

const gradeMap = computed(() => {
  const m = {}
  for (const s of (gradePreview.value?.students || [])) m[s.matrix_no] = s
  return m
})

const examRows = computed(() => {
  const gm = gradeMap.value
  const comp = compareResults.value?.rows || []
  const compIds = new Set(comp.map(r => r.student_id))
  const rows = []
  for (const s of (gradePreview.value?.students || [])) {
    const fails = (s.subjects || []).filter(x => !isPass(x.grade)).length
    const inComp = compIds.has(s.matrix_no)
    const compRow = inComp ? comp.find(r => r.student_id === s.matrix_no) : null
    rows.push({
      student_id: s.matrix_no,
      student_name: s.full_name || compRow?.student_name || '-',
      cgpa: s.cgpa,
      standing: s.standing,
      subjects: s.subjects || [],
      fails,
      status: !inComp && comp.length ? 'extra' : (fails > 0 ? 'fail' : 'pass'),
    })
  }
  if (comp.length) {
    for (const r of comp) {
      if (!gm[r.student_id]) {
        rows.push({ student_id: r.student_id, student_name: r.student_name || '-', cgpa: null, standing: null, subjects: [], fails: 0, status: 'no_result' })
      }
    }
  }
  return rows
})

const examCounts = computed(() => {
  const c = { all: 0, pass: 0, fail: 0, no_result: 0, extra: 0 }
  for (const r of examRows.value) { c.all++; c[r.status]++ }
  return c
})

const examPassRate = computed(() => {
  const graded = examCounts.value.pass + examCounts.value.fail
  return graded ? Math.round((examCounts.value.pass / graded) * 100) : 0
})

const filteredExamRows = computed(() => {
  let rows = [...examRows.value]
  if (examFilter.value !== 'all') rows = rows.filter(r => r.status === examFilter.value)
  rows.sort((a, b) => {
    switch (examSortBy.value) {
      case 'most_fails': return (b.fails - a.fails) || a.student_id.localeCompare(b.student_id)
      case 'cgpa_asc': return (a.cgpa ?? 9) - (b.cgpa ?? 9) || a.student_id.localeCompare(b.student_id)
      case 'cgpa_desc': return (b.cgpa ?? 0) - (a.cgpa ?? 0) || a.student_id.localeCompare(b.student_id)
      case 'name_asc': return (a.student_name || '').localeCompare(b.student_name || '')
      case 'id_desc': return b.student_id.localeCompare(a.student_id)
      default: return a.student_id.localeCompare(b.student_id)
    }
  })
  return rows
})

const doGradePreview = async () => {
  if (!gradeFiles.value.length) return
  gradeUploading.value = true
  compareError.value = ''
  try {
    const formData = new FormData()
    gradeFiles.value.forEach(f => formData.append('grade_files[]', f))
    const token = localStorage.getItem('token')
    const res = await fetch(import.meta.env.VITE_API_BASE_URL + '/api/admin/grades/preview', {
      method: 'POST',
      headers: { 'Accept': 'application/json', Authorization: token ? `Bearer ${token}` : '' },
      body: formData,
    })
    if (!res.ok) {
      const errData = await res.json().catch(() => ({}))
      throw new Error(errData?.error || errData?.message || `Upload failed (${res.status})`)
    }
    const data = await res.json()
    if (data?.error) throw new Error(data.error)
    gradePreview.value = data
    planPreviewTab.value = 'results'
  } catch (e) {
    compareError.value = e.message || 'Failed to preview grade file.'
  } finally {
    gradeUploading.value = false
  }
}

const onPlanFiles = (e) => { planFiles.value = Array.from(e.target.files || []); planPreview.value = null; compareResults.value = null; compareError.value = '' }
const onActualFile = (e) => { actualFile.value = e.target.files?.[0] || null; actualPreview.value = null; compareResults.value = null; compareError.value = '' }

const rowStatus = (r) => {
  if (r.in_plan && !r.in_actual) return 'not_enrolled'
  if (!r.in_plan && r.in_actual) return 'extra'
  if (r.in_plan && r.in_actual) {
    if (r.planned_not_taken?.length > 0) return 'partial'
    if (r.taken_not_planned?.length > 0) return 'enrolled_extra'
    return 'enrolled'
  }
  return 'enrolled'
}

const statusOrder = { not_enrolled: 0, partial: 1, extra: 2, enrolled_extra: 3, enrolled: 4 }

const filteredRows = computed(() => {
  if (!compareResults.value?.rows) return []
  let rows = [...compareResults.value.rows]
  if (resultFilter.value !== 'all') {
    rows = rows.filter(r => rowStatus(r) === resultFilter.value)
  }
  rows.sort((a, b) => {
    switch (sortBy.value) {
      case 'id_asc': return a.student_id.localeCompare(b.student_id)
      case 'id_desc': return b.student_id.localeCompare(a.student_id)
      case 'name_asc': return (a.student_name || '').localeCompare(b.student_name || '')
      case 'name_desc': return (b.student_name || '').localeCompare(a.student_name || '')
      case 'status': return (statusOrder[rowStatus(a)] - statusOrder[rowStatus(b)]) || a.student_id.localeCompare(b.student_id)
      case 'most_missing': return (b.planned_not_taken?.length ?? 0) - (a.planned_not_taken?.length ?? 0) || a.student_id.localeCompare(b.student_id)
      case 'most_extra': return (b.taken_not_planned?.length ?? 0) - (a.taken_not_planned?.length ?? 0) || a.student_id.localeCompare(b.student_id)
      default: return a.student_id.localeCompare(b.student_id)
    }
  })
  return rows
})

const filterCounts = computed(() => {
  if (!compareResults.value?.rows) return { all: 0, not_enrolled: 0, partial: 0, enrolled: 0, enrolled_extra: 0, extra: 0 }
  const counts = { all: 0, not_enrolled: 0, partial: 0, enrolled: 0, enrolled_extra: 0, extra: 0 }
  for (const r of compareResults.value.rows) {
    counts.all++
    counts[rowStatus(r)]++
  }
  return counts
})

const doPlanPreview = async () => {
  if (!planFiles.value.length) return
  planUploading.value = true
  compareError.value = ''
  compareResults.value = null
  try {
    const formData = new FormData()
    planFiles.value.forEach(f => formData.append('plan_files[]', f))
    const token = localStorage.getItem('token')
    const res = await fetch(import.meta.env.VITE_API_BASE_URL + '/api/admin/plan-actual/preview/plan', {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        Authorization: token ? `Bearer ${token}` : '',
      },
      body: formData,
    })
    if (!res.ok) {
      const errData = await res.json().catch(() => ({}))
      throw new Error(errData?.error || errData?.message || `Upload failed (${res.status})`)
    }
    const data = await res.json()
    if (data?.error) throw new Error(data.error)
    planPreview.value = data
    planPreviewTab.value = 'plan'
  } catch (e) {
    compareError.value = e.message || 'Failed to preview plan file.'
  } finally {
    planUploading.value = false
  }
}

const doActualPreview = async () => {
  if (!actualFile.value) return
  actualUploading.value = true
  compareError.value = ''
  compareResults.value = null
  try {
    const formData = new FormData()
    formData.append('actual_file', actualFile.value)
    const token = localStorage.getItem('token')
    const res = await fetch(import.meta.env.VITE_API_BASE_URL + '/api/admin/plan-actual/preview/actual', {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        Authorization: token ? `Bearer ${token}` : '',
      },
      body: formData,
    })
    if (!res.ok) {
      const errData = await res.json().catch(() => ({}))
      throw new Error(errData?.error || errData?.message || `Upload failed (${res.status})`)
    }
    const data = await res.json()
    if (data?.error) throw new Error(data.error)
    actualPreview.value = data
    planPreviewTab.value = 'actual'
  } catch (e) {
    compareError.value = e.message || 'Failed to preview actual file.'
  } finally {
    actualUploading.value = false
  }
}

const doPlanActualCompare = async () => {
  if (!planFiles.value.length || !actualFile.value) return
  comparing.value = true
  compareError.value = ''
  compareResults.value = null
  const controller = new AbortController()
  const timeout = setTimeout(() => controller.abort(), 180000)
  try {
    const formData = new FormData()
    planFiles.value.forEach(f => formData.append('plan_files[]', f))
    formData.append('actual_file', actualFile.value)
    const token = localStorage.getItem('token')
    const res = await fetch(import.meta.env.VITE_API_BASE_URL + '/api/admin/plan-actual/compare', {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        Authorization: token ? `Bearer ${token}` : '',
      },
      body: formData,
      signal: controller.signal,
    })
    clearTimeout(timeout)
    if (!res.ok) {
      const errData = await res.json().catch(() => ({}))
      throw new Error(errData?.error || errData?.message || `Comparison failed (${res.status})`)
    }
    const data = await res.json()
    if (data?.error) throw new Error(data.error)
    compareResults.value = data
  } catch (e) {
    if (e.name === 'AbortError') {
      compareError.value = 'Comparison timed out (180s). Try fewer/smaller files.'
    } else {
      compareError.value = e.message || 'Failed to compare plan vs actual.'
    }
  } finally {
    comparing.value = false
  }
}

const downloadReport = async () => {
  if (!compareResults.value?.rows) return
  reporting.value = true
  compareError.value = ''
  try {
    const ExcelJS = (await import('exceljs')).default
    const wb = new ExcelJS.Workbook()
    wb.creator = 'TCMS Plan vs Actual'
    wb.created = new Date()

    const counts = filterCounts.value
    const summary = compareResults.value.summary || {}
    const notEnrolled = (summary.students_in_plan ?? 0) - (counts.enrolled + counts.partial + counts.enrolled_extra)

    // Summary sheet
    const sum = wb.addWorksheet('Summary')
    sum.columns = [{ width: 34 }, { width: 14 }]
    const summaryRows = [
      ['Metric', 'Count'],
      ['Total Students Detected', (summary.students_in_plan ?? 0) + counts.extra],
      ['Students in Plan', summary.students_in_plan ?? 0],
      ['Students in Actual', summary.students_in_actual ?? 0],
      ['Enrolled (matched)', counts.enrolled],
      ['Enrolled + Extra courses', counts.enrolled_extra],
      ['Not Enrolled', notEnrolled],
      ['Partial (missing subjects)', counts.partial],
      ['Extra students', counts.extra],
    ]
    summaryRows.forEach((r, i) => {
      const row = sum.addRow(r)
      if (i === 0) {
        row.font = { bold: true, color: { argb: 'FFFFFFFF' } }
        row.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E3A8A' } }
      }
    })

    // Problem Students sheet (exclude Enrolled matched)
    const ws = wb.addWorksheet('Problem Students')
    ws.columns = [
      { header: '#', width: 6 },
      { header: 'Student ID', width: 16 },
      { header: 'Name', width: 28 },
      { header: 'Status', width: 20 },
      { header: 'Planned Subjects', width: 40 },
      { header: 'Enrolled Subjects', width: 40 },
      { header: 'Missing (planned not taken)', width: 30 },
      { header: 'Extra (taken not planned)', width: 30 },
    ]
    ws.getRow(1).font = { bold: true, color: { argb: 'FFFFFFFF' } }
    ws.getRow(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E3A8A' } }
    ws.views = [{ state: 'frozen', ySplit: 1 }]
    ws.autoFilter = { from: 'D1', to: 'D1' }

    const statusColors = {
      not_enrolled: 'FFFEE2E2',
      partial: 'FFFEF3C7',
      enrolled_extra: 'FFCFFAFE',
      extra: 'FFDBEAFE',
    }
    const statusLabel = { not_enrolled: 'Not Enrolled', partial: 'Partial', enrolled_extra: 'Enrolled + Extra courses', extra: 'Extra students' }

    const problemRows = compareResults.value.rows.filter(r => rowStatus(r) !== 'enrolled')
    let idx = 0
    for (const r of problemRows) {
      idx++
      const st = rowStatus(r)
      const planned = (r.planned || []).map(c => c.code + (c.marker ? ` (${c.marker})` : '')).join(', ')
      const taken = (r.taken || []).map(c => c.code).join(', ')
      const missing = (r.planned_not_taken || []).join(', ')
      const extra = (r.taken_not_planned || []).join(', ')
      const row = ws.addRow([idx, r.student_id, r.student_name || '-', statusLabel[st] || st, planned || '-', taken || '-', missing || '-', extra || '-'])
      const fill = statusColors[st] || 'FFFFFFFF'
      row.eachCell(cell => { cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: fill } } })
      row.getCell(4).font = { bold: true }
    }

    // Grade Results sheet (respects current exam filter)
    if (gradePreview.value) {
      const gws = wb.addWorksheet('Grade Results')
      gws.columns = [
        { header: '#', width: 6 },
        { header: 'Student ID', width: 16 },
        { header: 'Name', width: 28 },
        { header: 'CGPA', width: 10 },
        { header: 'Subjects (Grade)', width: 50 },
        { header: 'Status', width: 16 },
        { header: 'Result', width: 24 },
      ]
      gws.getRow(1).font = { bold: true, color: { argb: 'FFFFFFFF' } }
      gws.getRow(1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E3A8A' } }
      gws.views = [{ state: 'frozen', ySplit: 1 }]
      gws.autoFilter = { from: 'F1', to: 'F1' }

      const gstatusColors = { pass: 'FFD1FAE5', fail: 'FFFEE2E2', no_result: 'FFF1F5F9', extra: 'FFDBEAFE' }
      const gstatusLabel = { pass: 'Passed', fail: 'Failed', no_result: 'No Result Yet', extra: 'Extra students' }
      let gidx = 0
      for (const r of filteredExamRows.value) {
        gidx++
        const subjects = (r.subjects || []).map(s => `${s.code} ${s.grade} · ${isPass(s.grade) ? 'Pass' : 'Fail'}`).join(', ')
        const result = (r.status === 'pass' || r.status === 'fail')
          ? `${(r.subjects || []).filter(s => isPass(s.grade)).length}/${(r.subjects || []).length} passed`
          : (gstatusLabel[r.status] || r.status)
        const row = gws.addRow([gidx, r.student_id, r.student_name || '-', r.cgpa ?? '-', subjects || '-', gstatusLabel[r.status] || r.status, result])
        const fill = gstatusColors[r.status] || 'FFFFFFFF'
        row.eachCell(cell => { cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: fill } } })
        row.getCell(6).font = { bold: true }
      }
    }

    const buf = await wb.xlsx.writeBuffer()
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    const d = new Date()
    const stamp = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
    a.href = url
    a.download = `Plan_vs_Actual_Report_${stamp}.xlsx`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
  } catch (e) {
    compareError.value = 'Failed to generate report: ' + (e.message || e)
  } finally {
    reporting.value = false
  }
}
</script>

<template>
  <div>
    <PageHeader title="Plan vs Actual Comparison" description="Compare study plan vs TCMS enrolment. Upload all intake study plan files plus the TCMS actual enrolment list to see which students enrolled and which subjects they took." />

    <div class="bg-white border border-slate-200 rounded-xl p-4 mt-4">
      <!-- File uploads -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="border border-slate-200 rounded-lg p-3 space-y-2">
          <div class="font-medium text-sm text-slate-900">Step 1 — Plan Files (Study Plan, multiple intakes)</div>
          <div class="flex flex-wrap items-center gap-2">
            <input type="file" accept=".xlsx,.xls,.xlsm,.csv" multiple @change="onPlanFiles" class="text-sm" />
            <button @click="doPlanPreview" :disabled="!planFiles.length || planUploading" class="px-3 py-1.5 bg-slate-800 text-white rounded text-sm disabled:opacity-40">{{ planUploading ? 'Parsing...' : 'Upload & Preview' }}</button>
          </div>
          <div class="text-xs text-slate-500">Upload all intake study plans (e.g. 2022-2023, 2024, 2025-2026). Merged by matric no. Any non-empty cell counts as planned (marker shown in brackets); Graduated/Withdrawn/Deferred students excluded.</div>
          <div v-if="planFiles.length" class="text-xs text-slate-600">{{ planFiles.length }} file(s): {{ planFiles.map(f => f.name).join(', ') }}</div>
        </div>
        <div class="border border-slate-200 rounded-lg p-3 space-y-2">
          <div class="font-medium text-sm text-slate-900">Step 2 — Actual File (Enrolment)</div>
          <div class="flex flex-wrap items-center gap-2">
            <input type="file" accept=".xlsx,.xls,.xlsm,.csv" @change="onActualFile" class="text-sm" />
            <button @click="doActualPreview" :disabled="!actualFile || actualUploading" class="px-3 py-1.5 bg-slate-800 text-white rounded text-sm disabled:opacity-40">{{ actualUploading ? 'Parsing...' : 'Upload & Preview' }}</button>
          </div>
          <div class="text-xs text-slate-500">Enrolment list: student_id/subject_code or List of Students with Courses format.</div>
        </div>
      </div>

      <div class="border border-slate-200 rounded-lg p-3 space-y-2 mt-4">
        <div class="font-medium text-sm text-slate-900">Step 3 — Grade File(s) (Optional, Exam Results)</div>
        <div class="flex flex-wrap items-center gap-2">
          <input type="file" accept=".xlsx,.xls,.csv,.txt" multiple @change="onGradeFiles" class="text-sm" />
          <button @click="doGradePreview" :disabled="!gradeFiles.length || gradeUploading" class="px-3 py-1.5 bg-slate-800 text-white rounded text-sm disabled:opacity-40">{{ gradeUploading ? 'Parsing...' : 'Upload & Preview' }}</button>
        </div>
        <div class="text-xs text-slate-500">TCMS Analysis of Student Grades export. Pass/Fail is based on the GRADE LETTER (score is reference only). Toggle Undergraduate / Postgraduate in Exam Results. Students without grades show as "No Result Yet".</div>
        <div v-if="gradeFiles.length" class="text-xs text-slate-600">{{ gradeFiles.length }} file(s): {{ gradeFiles.map(f => f.name).join(', ') }}</div>
      </div>

      <div v-if="compareError" class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-3 text-sm">{{ compareError }}</div>

      <!-- Individual previews (toggleable) -->
      <div v-if="planPreview || actualPreview || gradePreview" class="space-y-3">
        <div class="flex gap-2">
          <button @click="planPreviewTab = 'plan'" :class="planPreviewTab==='plan' ? 'bg-blue-900 text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-3 py-1 rounded text-sm">Plan Preview</button>
          <button @click="planPreviewTab = 'actual'" :class="planPreviewTab==='actual' ? 'bg-blue-900 text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-3 py-1 rounded text-sm">Actual Preview</button>
          <button v-if="gradePreview" @click="planPreviewTab = 'results'" :class="planPreviewTab==='results' ? 'bg-blue-900 text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-3 py-1 rounded text-sm">Results Preview</button>
        </div>

        <div v-if="planPreviewTab === 'plan' && planPreview" class="bg-slate-50 border border-slate-200 rounded-lg p-3 overflow-auto max-h-[15rem]">
          <div class="text-xs font-medium text-slate-700 mb-2">Plan: {{ planPreview.summary?.students ?? 0 }} student(s), {{ planPreview.summary?.planned_total ?? 0 }} planned subject(s)</div>
          <table class="min-w-full text-xs">
            <thead class="bg-slate-100 text-slate-600 sticky top-0">
              <tr><th class="px-2 py-1 text-left">Student ID</th><th class="px-2 py-1 text-left">Planned Subjects</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="s in planPreview.students" :key="s.matrix_no" class="hover:bg-white">
                <td class="px-2 py-1 font-medium">{{ s.matrix_no }}</td>
                <td class="px-2 py-1">
                  <div class="flex flex-wrap gap-1">
                    <span v-for="(c,i) in (s.planned||[])" :key="i" class="inline-block px-1.5 py-0.5 bg-blue-100 border border-blue-200 rounded text-blue-800 text-xs">{{ c.code }}{{ c.marker ? ' (' + c.marker + ')' : '' }}</span>
                  </div>
                  <span v-if="!(s.planned||[]).length" class="text-slate-400">-</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="planPreviewTab === 'actual' && actualPreview" class="bg-slate-50 border border-slate-200 rounded-lg p-3 overflow-auto max-h-[15rem]">
          <div class="text-xs font-medium text-slate-700 mb-2">Actual: {{ actualPreview.summary?.students ?? 0 }} student(s), {{ actualPreview.summary?.taken_total ?? 0 }} taken subject(s)</div>
          <table class="min-w-full text-xs">
            <thead class="bg-slate-100 text-slate-600 sticky top-0">
              <tr><th class="px-2 py-1 text-left">Student ID</th><th class="px-2 py-1 text-left">Taken Subjects</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="s in actualPreview.students" :key="s.matrix_no" class="hover:bg-white">
                <td class="px-2 py-1 font-medium">{{ s.matrix_no }}</td>
                <td class="px-2 py-1">
                  <div class="flex flex-wrap gap-1">
                    <span v-for="(c,i) in (s.taken||[])" :key="i" class="inline-block px-1.5 py-0.5 bg-emerald-100 border border-emerald-200 rounded text-emerald-800 text-xs">{{ c.code }}</span>
                  </div>
                  <span v-if="!(s.taken||[]).length" class="text-slate-400">-</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="planPreviewTab === 'results' && gradePreview" class="bg-slate-50 border border-slate-200 rounded-lg p-3 overflow-auto max-h-[15rem]">
          <div class="text-xs font-medium text-slate-700 mb-2">Results: {{ gradePreview.summary?.students ?? 0 }} student(s), {{ gradePreview.summary?.subjects_total ?? 0 }} subject result(s) · {{ gradePreview.summary?.session || '' }} · {{ gradePreview.summary?.program || '' }}</div>
          <table class="min-w-full text-xs">
            <thead class="bg-slate-100 text-slate-600 sticky top-0">
              <tr><th class="px-2 py-1 text-left">Student ID</th><th class="px-2 py-1 text-left">Name</th><th class="px-2 py-1 text-left">Subjects (Grade)</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="s in gradePreview.students" :key="s.matrix_no" class="hover:bg-white">
                <td class="px-2 py-1 font-medium">{{ s.matrix_no }}</td>
                <td class="px-2 py-1">{{ s.full_name || '-' }}</td>
                <td class="px-2 py-1">
                  <div class="flex flex-wrap gap-1">
                    <span v-for="(c,i) in (s.subjects||[])" :key="i" :class="isPass(c.grade) ? 'bg-emerald-100 border-emerald-200 text-emerald-800' : 'bg-red-100 border-red-200 text-red-700'" class="inline-block px-1.5 py-0.5 border rounded text-xs">{{ c.code }} {{ c.grade }}</span>
                  </div>
                  <span v-if="!(s.subjects||[]).length" class="text-slate-400">-</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      <div v-if="planPreview && actualPreview" class="pt-2 flex flex-wrap items-center gap-2">
        <button @click="doPlanActualCompare" :disabled="comparing" class="px-4 py-2 bg-blue-900 text-white rounded-lg text-sm hover:bg-blue-800 disabled:opacity-40">{{ comparing ? 'Comparing...' : (compareResults ? 'Re-compare' : 'Compare Plan vs Actual') }}</button>
        <button v-if="compareResults" @click="downloadReport" :disabled="reporting" class="px-4 py-2 bg-emerald-700 text-white rounded-lg text-sm hover:bg-emerald-600 disabled:opacity-40">{{ reporting ? 'Generating...' : 'Download Report' }}</button>
        <span class="text-xs text-slate-500">{{ planFiles.length }} plan file(s) merged, {{ planPreview.summary?.students ?? 0 }} student(s) in plan.</span>
      </div>

      <!-- Progress bar -->
      <div v-if="comparing" class="space-y-2">
        <div class="w-full bg-slate-200 rounded-full h-2.5 overflow-hidden">
          <div class="bg-blue-600 h-2.5 rounded-full animate-pulse" style="width: 100%"></div>
        </div>
        <div class="text-xs text-slate-500 text-center">Merging plan files, parsing TCMS data, and comparing {{ planPreview?.summary?.students ?? 0 }} students...</div>
      </div>

      <!-- Comparison results -->
      <div v-if="compareResults" class="space-y-4">
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-8 gap-3 mt-2">
          <div class="bg-indigo-100 border border-indigo-300 rounded-lg p-3"><div class="text-xs font-medium text-indigo-700">Total Students Detected</div><div class="text-lg font-semibold text-indigo-900">{{ (compareResults.summary?.students_in_plan ?? 0) + filterCounts.extra }}</div></div>
          <div class="bg-indigo-100 border border-indigo-300 rounded-lg p-3"><div class="text-xs font-medium text-indigo-700">Students in Plan</div><div class="text-lg font-semibold text-indigo-900">{{ compareResults.summary?.students_in_plan ?? 0 }}</div></div>
          <div class="bg-indigo-100 border border-indigo-300 rounded-lg p-3"><div class="text-xs font-medium text-indigo-700">Students in Actual</div><div class="text-lg font-semibold text-indigo-900">{{ compareResults.summary?.students_in_actual ?? 0 }}</div></div>
          <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-3"><div class="text-xs text-emerald-700">Enrolled (matched)</div><div class="text-lg font-semibold text-emerald-800">{{ filterCounts.enrolled }}</div></div>
          <div class="bg-cyan-50 border border-cyan-200 rounded-lg p-3"><div class="text-xs text-cyan-700">Enrolled + Extra courses</div><div class="text-lg font-semibold text-cyan-800">{{ filterCounts.enrolled_extra }}</div></div>
          <div class="bg-red-50 border border-red-200 rounded-lg p-3"><div class="text-xs text-red-700">Not Enrolled</div><div class="text-lg font-semibold text-red-800">{{ (compareResults.summary?.students_in_plan ?? 0) - (filterCounts.enrolled + filterCounts.partial + filterCounts.enrolled_extra) }}</div></div>
          <div class="bg-amber-50 border border-amber-200 rounded-lg p-3"><div class="text-xs text-amber-700">Partial (missing subjects)</div><div class="text-lg font-semibold text-amber-800">{{ filterCounts.partial }}</div></div>
          <div class="bg-blue-50 border border-blue-200 rounded-lg p-3"><div class="text-xs text-blue-700">Extra students</div><div class="text-lg font-semibold text-blue-800">{{ filterCounts.extra }}</div></div>
        </div>

        <!-- Status legend -->
        <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
          <table class="min-w-full text-xs">
            <thead class="bg-slate-100 text-slate-600">
              <tr>
                <th class="px-3 py-2 text-left font-medium">Status</th>
                <th class="px-3 py-2 text-left font-medium">Count</th>
                <th class="px-3 py-2 text-left font-medium">Description</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr>
                <td class="px-3 py-2"><span class="inline-block px-2 py-0.5 rounded text-xs bg-emerald-100 text-emerald-700 font-medium">Enrolled</span></td>
                <td class="px-3 py-2 font-semibold text-slate-900">{{ filterCounts.enrolled }}</td>
                <td class="px-3 py-2 text-slate-600">In plan &amp; actual, all planned subjects taken, no extra</td>
              </tr>
              <tr>
                <td class="px-3 py-2"><span class="inline-block px-2 py-0.5 rounded text-xs bg-cyan-100 text-cyan-700 font-medium">Enrolled + Extra courses</span></td>
                <td class="px-3 py-2 font-semibold text-slate-900">{{ filterCounts.enrolled_extra }}</td>
                <td class="px-3 py-2 text-slate-600">In plan &amp; actual, all planned taken plus extra subject(s) not in plan</td>
              </tr>
              <tr>
                <td class="px-3 py-2"><span class="inline-block px-2 py-0.5 rounded text-xs bg-red-100 text-red-700 font-medium">Not Enrolled</span></td>
                <td class="px-3 py-2 font-semibold text-slate-900">{{ (compareResults.summary?.students_in_plan ?? 0) - (filterCounts.enrolled + filterCounts.partial + filterCounts.enrolled_extra) }}</td>
                <td class="px-3 py-2 text-slate-600">In plan, name not in TCMS</td>
              </tr>
              <tr>
                <td class="px-3 py-2"><span class="inline-block px-2 py-0.5 rounded text-xs bg-amber-100 text-amber-700 font-medium">Partial</span></td>
                <td class="px-3 py-2 font-semibold text-slate-900">{{ filterCounts.partial }}</td>
                <td class="px-3 py-2 text-slate-600">In both, some planned subjects not taken</td>
              </tr>
              <tr>
                <td class="px-3 py-2"><span class="inline-block px-2 py-0.5 rounded text-xs bg-blue-100 text-blue-700 font-medium">Extra students</span></td>
                <td class="px-3 py-2 font-semibold text-slate-900">{{ filterCounts.extra }}</td>
                <td class="px-3 py-2 text-slate-600">Name not in plan, but enrolled subjects in TCMS</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Filter buttons + Sort dropdown -->
        <div class="flex flex-wrap items-center gap-2">
          <button @click="resultFilter = 'all'" :class="resultFilter==='all' ? 'bg-slate-800 text-white' : 'bg-white text-slate-600 border border-slate-200'" class="px-3 py-1 rounded text-xs">All ({{ filterCounts.all }})</button>
          <button @click="resultFilter = 'not_enrolled'" :class="resultFilter==='not_enrolled' ? 'bg-red-600 text-white' : 'bg-white text-red-700 border border-red-200'" class="px-3 py-1 rounded text-xs">Not Enrolled ({{ filterCounts.not_enrolled }})</button>
          <button @click="resultFilter = 'partial'" :class="resultFilter==='partial' ? 'bg-amber-500 text-white' : 'bg-white text-amber-700 border border-amber-200'" class="px-3 py-1 rounded text-xs">Partial ({{ filterCounts.partial }})</button>
          <button @click="resultFilter = 'enrolled'" :class="resultFilter==='enrolled' ? 'bg-emerald-600 text-white' : 'bg-white text-emerald-700 border border-emerald-200'" class="px-3 py-1 rounded text-xs">Enrolled ({{ filterCounts.enrolled }})</button>
          <button @click="resultFilter = 'enrolled_extra'" :class="resultFilter==='enrolled_extra' ? 'bg-cyan-600 text-white' : 'bg-white text-cyan-700 border border-cyan-200'" class="px-3 py-1 rounded text-xs">Enrolled + Extra courses ({{ filterCounts.enrolled_extra }})</button>
          <button @click="resultFilter = 'extra'" :class="resultFilter==='extra' ? 'bg-blue-600 text-white' : 'bg-white text-blue-700 border border-blue-200'" class="px-3 py-1 rounded text-xs">Extra students ({{ filterCounts.extra }})</button>
          <div class="ml-auto flex items-center gap-1">
            <label class="text-xs text-slate-500">Sort:</label>
            <select v-model="sortBy" class="text-xs border border-slate-200 rounded px-2 py-1 bg-white">
              <option value="id_asc">Student ID (A-Z)</option>
              <option value="id_desc">Student ID (Z-A)</option>
              <option value="name_asc">Name (A-Z)</option>
              <option value="name_desc">Name (Z-A)</option>
              <option value="status">Status (Not Enrolled first)</option>
              <option value="most_missing">Most Missing Subjects</option>
              <option value="most_extra">Most Extra Subjects</option>
            </select>
          </div>
        </div>

        <!-- Side-by-side comparison table -->
        <div v-if="filteredRows.length">
          <h3 class="font-medium text-slate-900 mb-2">Per-Student Comparison</h3>
          <div class="overflow-auto border border-slate-200 rounded-lg max-h-[40rem]">
            <table class="min-w-full text-xs">
              <thead class="bg-slate-100 text-slate-600 sticky top-0 z-10">
                <tr>
                  <th class="px-2 py-2 text-left border-b border-slate-200">#</th>
                  <th class="px-2 py-2 text-left border-b border-slate-200">Student ID</th>
                  <th class="px-2 py-2 text-left border-b border-slate-200">Name</th>
                  <th class="px-2 py-2 text-left border-b border-slate-200 bg-blue-50 text-blue-700">Planned (Study Plan)</th>
                  <th class="px-2 py-2 text-left border-b border-slate-200 bg-emerald-50 text-emerald-700">Enrolled (TCMS)</th>
                  <th class="px-2 py-2 text-left border-b border-slate-200">Status</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="(r, idx) in filteredRows" :key="r.student_id" :class="{
                  'bg-red-50': rowStatus(r) === 'not_enrolled',
                  'bg-amber-50': rowStatus(r) === 'partial',
                  'bg-cyan-50': rowStatus(r) === 'enrolled_extra',
                  'bg-blue-50': rowStatus(r) === 'extra'
                }" class="align-top hover:opacity-80">
                  <td class="px-2 py-2 text-slate-400 whitespace-nowrap">{{ idx + 1 }}</td>
                  <td class="px-2 py-2 font-medium whitespace-nowrap">{{ r.student_id }}</td>
                  <td class="px-2 py-2 text-slate-900">{{ r.student_name || '-' }}</td>
                  <td class="px-2 py-2">
                    <div v-if="(r.planned||[]).length" class="flex flex-wrap gap-1">
                      <span v-for="(c,i) in r.planned" :key="i" :class="r.matched?.includes(c.code) ? 'bg-emerald-100 border-emerald-200 text-emerald-800' : 'bg-amber-100 border-amber-200 text-amber-800'" class="inline-block px-1.5 py-0.5 border rounded text-xs">{{ c.code }}{{ c.marker ? ' (' + c.marker + ')' : '' }}</span>
                    </div>
                    <span v-else class="text-slate-400">-</span>
                  </td>
                  <td class="px-2 py-2">
                    <div v-if="(r.taken||[]).length" class="flex flex-wrap gap-1">
                      <span v-for="(c,i) in r.taken" :key="i" :class="r.matched?.includes(c.code) ? 'bg-emerald-100 border-emerald-200 text-emerald-800' : 'bg-red-100 border-red-200 text-red-700'" class="inline-block px-1.5 py-0.5 border rounded text-xs">{{ c.code }}</span>
                    </div>
                    <span v-else class="text-red-500 font-medium">-</span>
                  </td>
                  <td class="px-2 py-2">
                    <span v-if="rowStatus(r) === 'not_enrolled'" class="inline-block px-2 py-0.5 rounded text-xs bg-red-100 text-red-700 font-medium">Not Enrolled</span>
                    <span v-else-if="rowStatus(r) === 'enrolled'" class="inline-block px-2 py-0.5 rounded text-xs bg-emerald-100 text-emerald-700 font-medium">Enrolled</span>
                    <span v-else-if="rowStatus(r) === 'enrolled_extra'" class="inline-block px-2 py-0.5 rounded text-xs bg-cyan-100 text-cyan-700 font-medium">Enrolled + Extra courses ({{ r.taken_not_planned?.length ?? 0 }} extra)</span>
                    <span v-else-if="rowStatus(r) === 'partial'" class="inline-block px-2 py-0.5 rounded text-xs bg-amber-100 text-amber-700 font-medium">Partial ({{ r.planned_not_taken?.length ?? 0 }} missing)</span>
                    <span v-else-if="rowStatus(r) === 'extra'" class="inline-block px-2 py-0.5 rounded text-xs bg-blue-100 text-blue-700 font-medium">Extra students</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-2 text-xs text-slate-500">Showing {{ filteredRows.length }} of {{ compareResults.rows?.length ?? 0 }} students. Green = matched, amber = planned but not taken, red = taken but not planned.</div>
        </div>
        <div v-else class="text-sm text-slate-500">No students match this filter.</div>
      </div>

      <!-- Exam Results -->
      <div v-if="gradePreview && compareResults" class="space-y-4 mt-4 pt-4 border-t border-slate-200">
        <div class="flex items-center flex-wrap gap-2">
          <h2 class="font-semibold text-slate-900">Exam Results</h2>
          <div class="inline-flex rounded-lg border border-slate-200 overflow-hidden">
            <button @click="examLevel = 'UG'" :class="examLevel==='UG' ? 'bg-blue-900 text-white' : 'bg-white text-slate-600 hover:bg-slate-100'" class="px-4 py-2 text-sm">Undergraduate</button>
            <button @click="examLevel = 'PG'" :class="examLevel==='PG' ? 'bg-blue-900 text-white' : 'bg-white text-slate-600 hover:bg-slate-100'" class="px-4 py-2 text-sm">Postgraduate</button>
          </div>
          <span class="ml-auto text-xs text-slate-500">{{ gradePreview.summary?.session || '' }} · {{ gradePreview.summary?.program || '' }} · {{ gradePreview.summary?.students ?? 0 }} student(s) with grades</span>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
          <div class="bg-indigo-100 border border-indigo-300 rounded-lg p-3"><div class="text-xs font-medium text-indigo-700">Students with Grades</div><div class="text-lg font-semibold text-indigo-900">{{ gradePreview.summary?.students ?? 0 }}</div></div>
          <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-3"><div class="text-xs text-emerald-700">Passed</div><div class="text-lg font-semibold text-emerald-800">{{ examCounts.pass }}</div></div>
          <div class="bg-red-50 border border-red-200 rounded-lg p-3"><div class="text-xs text-red-700">Failed</div><div class="text-lg font-semibold text-red-800">{{ examCounts.fail }}</div></div>
          <div class="bg-slate-50 border border-slate-200 rounded-lg p-3"><div class="text-xs text-slate-500">No Result Yet</div><div class="text-lg font-semibold text-slate-700">{{ examCounts.no_result }}</div></div>
          <div class="bg-blue-50 border border-blue-200 rounded-lg p-3"><div class="text-xs text-blue-700">Extra students</div><div class="text-lg font-semibold text-blue-800">{{ examCounts.extra }}</div></div>
          <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-3"><div class="text-xs text-emerald-700">Pass Rate</div><div class="text-lg font-semibold text-emerald-800">{{ examPassRate }}%</div></div>
        </div>

        <!-- Grading legend -->
        <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
          <table class="min-w-full text-xs">
            <thead class="bg-slate-100 text-slate-600">
              <tr>
                <th class="px-3 py-2 text-left font-medium">Grade</th>
                <th class="px-3 py-2 text-left font-medium">Score Range</th>
                <th class="px-3 py-2 text-left font-medium">Points</th>
                <th class="px-3 py-2 text-left font-medium">Result</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="g in gradeScale" :key="g.grade" :class="!isPass(g.grade) ? 'bg-red-50' : ''">
                <td class="px-3 py-1.5 font-medium" :class="!isPass(g.grade) ? 'text-red-700' : ''">{{ g.grade }}</td>
                <td class="px-3 py-1.5" :class="!isPass(g.grade) ? 'text-red-700' : ''">{{ g.range }}</td>
                <td class="px-3 py-1.5" :class="!isPass(g.grade) ? 'text-red-700' : ''">{{ g.points }}</td>
                <td class="px-3 py-1.5">
                  <span v-if="isPass(g.grade)" class="inline-block px-2 py-0.5 rounded text-xs bg-emerald-100 text-emerald-700 font-medium">Pass</span>
                  <span v-else class="inline-block px-2 py-0.5 rounded text-xs bg-red-100 text-red-700 font-medium">Fail</span>
                </td>
              </tr>
              <tr class="bg-emerald-50">
                <td class="px-3 py-1.5 font-medium">S</td><td class="px-3 py-1.5">Satisfactory</td><td class="px-3 py-1.5">—</td>
                <td class="px-3 py-1.5"><span class="inline-block px-2 py-0.5 rounded text-xs bg-emerald-100 text-emerald-700 font-medium">Pass</span></td>
              </tr>
              <tr class="bg-red-50">
                <td class="px-3 py-1.5 font-medium text-red-700">U</td><td class="px-3 py-1.5 text-red-700">Unsatisfactory</td><td class="px-3 py-1.5 text-red-700">—</td>
                <td class="px-3 py-1.5"><span class="inline-block px-2 py-0.5 rounded text-xs bg-red-100 text-red-700 font-medium">Fail</span></td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Exam filter + sort -->
        <div class="flex flex-wrap items-center gap-2">
          <button @click="examFilter = 'all'" :class="examFilter==='all' ? 'bg-slate-800 text-white' : 'bg-white text-slate-600 border border-slate-200'" class="px-3 py-1 rounded text-xs">All ({{ examCounts.all }})</button>
          <button @click="examFilter = 'fail'" :class="examFilter==='fail' ? 'bg-red-600 text-white' : 'bg-white text-red-700 border border-red-200'" class="px-3 py-1 rounded text-xs">Failed ({{ examCounts.fail }})</button>
          <button @click="examFilter = 'pass'" :class="examFilter==='pass' ? 'bg-emerald-600 text-white' : 'bg-white text-emerald-700 border border-emerald-200'" class="px-3 py-1 rounded text-xs">Passed ({{ examCounts.pass }})</button>
          <button @click="examFilter = 'no_result'" :class="examFilter==='no_result' ? 'bg-slate-600 text-white' : 'bg-white text-slate-600 border border-slate-200'" class="px-3 py-1 rounded text-xs">No Result ({{ examCounts.no_result }})</button>
          <button @click="examFilter = 'extra'" :class="examFilter==='extra' ? 'bg-blue-600 text-white' : 'bg-white text-blue-700 border border-blue-200'" class="px-3 py-1 rounded text-xs">Extra ({{ examCounts.extra }})</button>
          <div class="ml-auto flex items-center gap-1">
            <label class="text-xs text-slate-500">Sort:</label>
            <select v-model="examSortBy" class="text-xs border border-slate-200 rounded px-2 py-1 bg-white">
              <option value="id_asc">Student ID (A-Z)</option>
              <option value="id_desc">Student ID (Z-A)</option>
              <option value="name_asc">Name (A-Z)</option>
              <option value="most_fails">Most Failed Subjects</option>
              <option value="cgpa_asc">CGPA (low-high)</option>
              <option value="cgpa_desc">CGPA (high-low)</option>
            </select>
          </div>
        </div>

        <!-- Exam results table -->
        <div v-if="filteredExamRows.length" class="overflow-auto border border-slate-200 rounded-lg max-h-[40rem]">
          <table class="min-w-full text-xs">
            <thead class="bg-slate-100 text-slate-600 sticky top-0 z-10">
              <tr>
                <th class="px-2 py-2 text-left border-b border-slate-200">#</th>
                <th class="px-2 py-2 text-left border-b border-slate-200">Student ID</th>
                <th class="px-2 py-2 text-left border-b border-slate-200">Name</th>
                <th class="px-2 py-2 text-left border-b border-slate-200">CGPA</th>
                <th class="px-2 py-2 text-left border-b border-slate-200">Subjects (Grade)</th>
                <th class="px-2 py-2 text-left border-b border-slate-200">Result</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(r, idx) in filteredExamRows" :key="r.student_id" :class="{
                'bg-red-50': r.status === 'fail',
                'bg-blue-50': r.status === 'extra'
              }" class="align-top hover:opacity-80">
                <td class="px-2 py-2 text-slate-400 whitespace-nowrap">{{ idx + 1 }}</td>
                <td class="px-2 py-2 font-medium whitespace-nowrap">{{ r.student_id }}</td>
                <td class="px-2 py-2 text-slate-900">{{ r.student_name || '-' }}</td>
                <td class="px-2 py-2 whitespace-nowrap">{{ r.cgpa ?? '-' }}</td>
                <td class="px-2 py-2">
                  <div v-if="(r.subjects||[]).length" class="flex flex-wrap gap-1">
                    <span v-for="(s,i) in r.subjects" :key="i" :class="isPass(s.grade) ? 'bg-emerald-100 border-emerald-200 text-emerald-800' : 'bg-red-100 border-red-200 text-red-700'" class="inline-block px-1.5 py-0.5 border rounded text-xs">{{ s.code }} {{ s.grade }} · {{ isPass(s.grade) ? 'Pass' : 'Fail' }}</span>
                  </div>
                  <span v-else class="text-slate-400">-</span>
                </td>
                <td class="px-2 py-2">
                  <template v-if="r.status === 'pass' || r.status === 'fail'">
                    <span :class="r.status === 'fail' ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'" class="inline-block px-2 py-0.5 rounded text-xs font-medium">{{ (r.subjects||[]).filter(s => isPass(s.grade)).length }}/{{ (r.subjects||[]).length }} passed</span>
                  </template>
                  <span v-else-if="r.status === 'no_result'" class="inline-block px-2 py-0.5 rounded text-xs bg-slate-100 text-slate-600 font-medium">No Result Yet</span>
                  <span v-else-if="r.status === 'extra'" class="inline-block px-2 py-0.5 rounded text-xs bg-blue-100 text-blue-700 font-medium">Extra (not in plan/TCMS)</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="text-sm text-slate-500">No students match this filter.</div>
        <div class="text-xs text-slate-500">Showing {{ filteredExamRows.length }} of {{ examRows.length }}. Green = pass, red = fail (F). "No Result Yet" = student in plan/TCMS without grades. "Extra" = in grade file but not in plan/TCMS.</div>
      </div>
    </div>
  </div>
</template>
