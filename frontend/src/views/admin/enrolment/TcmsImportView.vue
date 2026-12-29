<script setup>
import { ref, computed, watch, onBeforeUnmount, onMounted, nextTick } from 'vue'
import { useRoute } from 'vue-router'
import PageHeader from '../../../components/ui/PageHeader.vue'
import { usePageSectionsStore } from '../../../stores/pageSections'

// Plan vs Actual comparison
const planFiles = ref([])
const actualFile = ref(null)
const planUploading = ref(false)
const actualUploading = ref(false)
const comparing = ref(false)
const planPreview = ref(null)
const actualPreview = ref(null)
const planPreviewTab = ref('plan')
const subjectsMeta = ref([])
const studyCollapsed = ref({})
const studyPdfBusy = ref('')
const compareResults = ref(null)
const compareError = ref('')
const resultFilter = ref('all')
const sortBy = ref('id_asc')
const reporting = ref(false)

// Load History (per-user saved comparisons)
const loadHistories = ref([])
const loadingHistories = ref(false)
const savingHistory = ref(false)
const showSaveHistoryDialog = ref(false)
const newHistoryName = ref('')

// Email draft (mailto:)
const emailDraftFilter = ref('not_enrolled')
const emailSelectedIds = ref(new Set())
const emailSubject = ref('Study Plan vs Enrollment — Action Required')
const emailBody = computed(() => {
  switch (emailDraftFilter.value) {
    case 'not_enrolled':
      return `Dear Student,

According to our records, your name does not appear in the current TCMS enrolment data, which indicates that you have not yet enrolled for the upcoming semester.

To avoid any delay in your academic progression, please complete your enrolment at your earliest convenience. If you believe this is an error or require assistance, kindly contact the Continuous Learning Centre.

Best regards,
Continuous Learning Centre`
    case 'partial':
      return `Dear Student,

A review of your enrolment shows that some subjects from your approved study plan have not been registered in TCMS for the upcoming semester.

Please ensure all remaining planned subjects are enrolled promptly to maintain your academic standing. If you need guidance on subject selection or encounter any issues, please reach out to the Continuous Learning Centre.

Best regards,
Continuous Learning Centre`
    case 'enrolled_extra':
      return `Dear Student,

Your enrolment includes subjects that are not part of your approved study plan. While additional subjects may be permitted in certain cases, unapproved enrolments can affect your credit load and graduation timeline.

Please verify these extra subjects with your programme coordinator or the Continuous Learning Centre to confirm whether they should remain on your record or be adjusted.

Best regards,
Continuous Learning Centre`
    default:
      return `Dear Student,

This email is regarding your study plan and current enrolment status. Please take any necessary action to ensure your enrolment aligns with your approved plan.

Best regards,
Continuous Learning Centre`
  }
})

// Rows for email draft, filtered by emailDraftFilter (only not_enrolled, partial, enrolled_extra)
// Each row includes the student data plus an `issue` string describing the specific problem
const emailDraftRows = computed(() => {
  if (!compareResults.value?.rows) return []
  const allowed = ['not_enrolled', 'partial', 'enrolled_extra']
  if (!allowed.includes(emailDraftFilter.value)) return []
  return compareResults.value.rows
    .filter(r => rowStatus(r) === emailDraftFilter.value)
    .map(r => {
      let issue = ''
      const st = rowStatus(r)
      if (st === 'not_enrolled') issue = 'Not enrolled in TCMS (name absent from enrolment data)'
      else if (st === 'partial') issue = `Missing ${r.planned_not_taken?.length ?? 0} planned subject(s): ${(r.planned_not_taken || []).join(', ') || '—'}`
      else if (st === 'enrolled_extra') issue = `Extra subject(s) not in study plan: ${(r.taken_not_planned || []).join(', ') || '—'}`
      return { ...r, issue }
    })
})

// Currently selected students for the mailto (by student_id)
const emailSelectedRows = computed(() => emailDraftRows.value.filter(r => emailSelectedIds.value.has(r.student_id)))

const toggleEmailSelectAll = (checked) => {
  if (checked) emailDraftRows.value.forEach(r => emailSelectedIds.value.add(r.student_id))
  else emailSelectedIds.value.clear()
}

const toggleEmailSelectOne = (studentId, checked) => {
  if (checked) emailSelectedIds.value.add(studentId)
  else emailSelectedIds.value.delete(studentId)
}

// Clear selection when filter changes, then select all by default
watch(emailDraftFilter, () => {
  emailSelectedIds.value.clear()
  nextTick(() => emailDraftRows.value.forEach(r => emailSelectedIds.value.add(r.student_id)))
})

// Also select all when emailDraftRows changes (e.g. initial load)
watch(emailDraftRows, (rows) => {
  if (rows.length) rows.forEach(r => emailSelectedIds.value.add(r.student_id))
}, { immediate: true })

// Grade / exam results
const gradeFiles = ref([])
const gradeUploading = ref(false)
const gradePreview = ref(null)
const examFilter = ref('all')
const examSortBy = ref('id_asc')

// Programme structures (12 programmes, add more later)
const PROGRAMMES = [
  { code: 'DIB-ODL', name: 'DIB-ODL', level: 'UG' },
  { code: 'DITN-ODL', name: 'DITN-ODL', level: 'UG' },
  { code: 'BBUS-ODL', name: 'BBUS-ODL', level: 'UG' },
  { code: 'BCSI-ODL', name: 'BCSI-ODL', level: 'UG' },
  { code: 'MBA-ODL', name: 'MBA-ODL', level: 'PG' },
  { code: 'EM-ODL', name: 'EM-ODL', level: 'PG' },
  { code: 'MIT-ODL', name: 'MIT-ODL', level: 'PG' },
  { code: 'MSCM-BIM-ODL', name: 'MSCM BIM-ODL', level: 'PG' },
  { code: 'MSFM-ODL', name: 'MSFM-ODL', level: 'PG' },
  { code: 'MSIPM-ODL', name: 'MSIPM-ODL', level: 'PG' },
  { code: 'DBA-ODL', name: 'DBA-ODL', level: 'PG' },
  { code: 'DED-ODL', name: 'DED-ODL', level: 'PG' },
]

// DBA programme structure (module code -> { name, credits }) - fetched from API,
// falls back to hardcoded values when API is unavailable
const DBA_STRUCTURE = {
  'DBA8601E': { name: 'Advanced Business Research Methods', credits: 6 },
  'DBA7106E': { name: 'Advanced Marketing Management', credits: 4 },
  'DBA7105E': { name: 'Accounting and Finance for Decision Making', credits: 4 },
  'DBA7102E': { name: 'Innovation and Technology Management', credits: 4 },
  'DBA7104E': { name: 'Advanced Statistics and Decision Analysis', credits: 4 },
  'DBA8302E': { name: 'Business Process Management', credits: 3 },
  'DBA8301E': { name: 'Advanced Managerial Economics', credits: 3 },
  'DBA7108E': { name: 'Strategic Human Resource Management', credits: 4 },
  'DBA7109E': { name: 'Corporate Entrepreneurial Strategies', credits: 4 },
  'DBA7110E': { name: 'Advanced Strategic Management', credits: 4 },
  'DBA7111E': { name: 'Dissertation', credits: 40, prereq: 'DBA8601E' },
}

// Programme structures by programme code
const PROGRAMME_STRUCTURES = {
  'DBA-ODL': DBA_STRUCTURE,
}

// Module list ([{code,name,credits}]) for a programme code ([] if not fed yet)
// Priority: fed hardcoded structure > plan-file metadata subjects as fallback
const programmeModules = (code) => {
  const fed = Object.entries(PROGRAMME_STRUCTURES[code] || {}).map(([c, info]) => ({ code: c, ...info }))
  if (fed.length) return fed
  // Fallback: unique subjects from plan-file metadata
  const seen = new Set()
  return (subjectsMeta.value || [])
    .filter(sm => {
      const k = normalizeCodeKey(sm.code)
      if (seen.has(k)) return false
      seen.add(k)
      return true
    })
    .map(sm => ({ code: sm.code, name: sm.code, credits: sm.credits ?? 0 }))
}

// Progress of one student against a module list: totals + remaining/failed subjects
const programmeProgress = (student, modules) => {
  let total = 0, passed = 0
  const remaining = [], failed = []
  for (const m of modules) {
    total += m.credits
    const g = studentGrade(student, m.code)
    if (g && isPass(g)) passed += m.credits
    else {
      remaining.push(m)
      if (g) failed.push({ ...m, grade: g })
    }
  }
  return { total, passed, remainingCredits: total - passed, remaining, failed }
}

// Suggested intake (term) planning: 5 intakes/year, max credits per term
const INTAKE_MONTHS = [
  { name: 'January', month: 0 }, { name: 'March', month: 2 }, { name: 'May/Jun', month: 5 },
  { name: 'August', month: 7 }, { name: 'October', month: 9 },
]
const TERM_CREDIT_CAP = 10
const nextIntakeTerm = (from = new Date()) => {
  for (const t of INTAKE_MONTHS) if (t.month >= from.getMonth()) return { ...t, year: from.getFullYear() }
  return { ...INTAKE_MONTHS[0], year: from.getFullYear() + 1 }
}
const followingIntake = (term) => {
  const i = INTAKE_MONTHS.findIndex(t => t.month === term.month)
  return i === INTAKE_MONTHS.length - 1 ? { ...INTAKE_MONTHS[0], year: term.year + 1 } : { ...INTAKE_MONTHS[i + 1], year: term.year }
}
const termLabel = (t) => `${t.name} ${t.year}`

// Chronological sort key for an intake label like "January 2027" (Infinity if unparseable)
const termSortKey = (label) => {
  const parts = String(label || '').trim().split(' ')
  const year = parseInt(parts.pop(), 10)
  const monthName = parts.join(' ')
  const term = INTAKE_MONTHS.find(t => t.name === monthName)
  return term && Number.isFinite(year) ? year * 12 + term.month : Infinity
}

// Intake choices offered in the Suggested Intake dropdowns (next 16 intakes)
const INTAKE_OPTIONS = (() => {
  const out = []
  let t = nextIntakeTerm()
  for (let i = 0; i < 16; i++) { out.push(termLabel(t)); t = followingIntake(t) }
  return out
})()

// Normalized matching key for course codes: letters + first 4 digits
// (e.g. "MGT 1105E-U" -> "MGT1105", "DBA7111E" -> "DBA7111")
const normalizeCodeKey = (code) => {
  const clean = (code || '').toUpperCase().replace(/[^A-Z0-9]/g, '')
  const m = clean.match(/([A-Z]{2,5})(\d{3,4})/)
  return m ? m[1] + m[2] : clean
}

// Extract prerequisite course keys from a raw prerequisite cell
// (handles "ECO 2103E", "MPU2182/ 2305", "PEP MPU2182/2305" style values)
const prereqKeysOf = (raw) => {
  if (!raw) return []
  const keys = [...String(raw).matchAll(/[A-Za-z]{2,5}\s?\d{3,4}/g)].map(x => normalizeCodeKey(x[0]))
  let lastLetters = ''
  for (const part of String(raw).split('/').map(p => p.trim()).filter(Boolean)) {
    const codeMatch = part.match(/([A-Za-z]{2,5})\s?\d{3,4}/)
    if (codeMatch) lastLetters = codeMatch[1].toUpperCase()
    else {
      const numMatch = part.match(/\d{3,4}/)
      if (numMatch && lastLetters) keys.push(lastLetters + numMatch[0])
    }
  }
  return [...new Set(keys)]
}

// Assign each remaining subject (not passed, incl. failed-to-retake) to a suggested
// intake, in structure order, packing up to `cap` credits per term. Modules heavier
// than the cap (e.g. dissertation) get a fresh term to themselves. A subject is never
// scheduled in the same/earlier term than its prerequisite (unless already passed).
// Manual per-subject overrides (code -> intake label) are applied on top of the
// auto-pack afterwards, bypassing the cap (the UI warns when a term then exceeds it).
const suggestIntakes = (student, modules, cap = TERM_CREDIT_CAP, prereqMap = {}, overrides = {}) => {
  const map = {}
  const terms = [nextIntakeTerm()]
  const termAt = (idx) => {
    while (terms.length <= idx) terms.push(followingIntake(terms[terms.length - 1]))
    return terms[idx]
  }
  const keyOf = (m) => normalizeCodeKey(m.code)
  const passedKeys = new Set((student.subjects || []).filter(x => x.grade && isPass(x.grade)).map(x => normalizeCodeKey(x.code)))
  const termOf = {}
  let termIdx = 0
  let used = 0
  for (const m of modules) {
    const g = studentGrade(student, m.code)
    if (g && isPass(g)) { termOf[keyOf(m)] = -1; continue }
    let minIdx = termIdx
    for (const pk of (prereqMap[keyOf(m)] || [])) {
      if (passedKeys.has(pk)) continue
      if (pk in termOf && termOf[pk] >= 0) minIdx = Math.max(minIdx, termOf[pk] + 1)
    }
    if (minIdx > termIdx) { termIdx = minIdx; used = 0 }
    if (m.credits > cap || (m.credits <= 0 && /diss/i.test(`${m.code} ${m.name || ''}`))) {
      if (used > 0) { termIdx++; used = 0 }
      map[m.code] = termLabel(termAt(termIdx)); termOf[keyOf(m)] = termIdx
      termIdx++; used = 0
      continue
    }
    if (used + m.credits > cap) { termIdx++; used = 0 }
    map[m.code] = termLabel(termAt(termIdx)); termOf[keyOf(m)] = termIdx
    used += m.credits
  }
  for (const [code, label] of Object.entries(overrides || {})) {
    if (code in map && label) map[code] = label
  }
  return map
}

// Compute remaining subjects for students based on fed programme structure
const dbaRemaining = computed(() => {
  const remMap = {}
  if (!gradePreview.value?.students?.length) return remMap
  for (const s of gradePreview.value.students) {
    const modules = activeModulesFor(s.matrix_no)
    const studentPassed = new Set()
    for (const sub of (s.subjects || [])) {
      if (isPass(sub.grade)) studentPassed.add(sub.code)
    }
    const remaining = []
    let creditsRem = 0
    const totalCredits = modules.reduce((sum, m) => sum + m.credits, 0)
    for (const m of modules) {
      if (!studentPassed.has(m.code)) {
        remaining.push(m)
        creditsRem += m.credits
      }
    }
    remMap[s.matrix_no] = { remaining, creditsRemaining: creditsRem, totalCredits }
  }
  return remMap
})

const selectedProgramme = ref('')

// Keep the sidebar section list (SimpleLayout) in sync with the sections
// below. Conditions mirror each section's v-if; Step 3 sections
// (exam/progress/studyPlan) only appear once a grade file is uploaded.
const pageSections = usePageSectionsStore()
const route = useRoute()
watch(() => !!compareResults.value, (v) => pageSections.setVisible('compare', v), { immediate: true })
watch(() => !!compareResults.value, (v) => pageSections.setVisible('emailDraft', v), { immediate: true })
watch(() => !!(gradePreview.value), (v) => pageSections.setVisible('exam', v), { immediate: true })
watch(() => !!(gradePreview.value && programmeModules(selectedProgramme.value).length), (v) => pageSections.setVisible('progress', v), { immediate: true })
watch(() => !!(gradePreview.value && programmeModules(selectedProgramme.value).length), (v) => pageSections.setVisible('studyPlan', v), { immediate: true })
onBeforeUnmount(() => pageSections.reset())

// Auto-set examLevel from programme
const examLevel = computed(() => {
  const p = PROGRAMMES.find(x => x.code === selectedProgramme.value)
  return p?.level || 'UG'
})

// Fail letters per level. UG: below C fails (+ dissertation U). PG: below B- fails (+ U). S always passes.
const FAIL_LETTERS = { UG: ['C-', 'D', 'F'], PG: ['C+', 'C', 'C-', 'D', 'F', 'U'] }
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

// Programme modules (from live programmeStructure, falls back to hardcoded)
const dbaModules = computed(() => programmeModules(selectedProgramme.value))

const studentGrade = (student, code) => {
  const sub = (student.subjects || []).find(x => x.code === code)
  return sub?.grade || ''
}

const dbaPassedCredits = (student) => {
  const modules = activeModulesFor(student.matrix_no)
  let total = 0
  for (const m of modules) {
    const g = studentGrade(student, m.code)
    if (g && isPass(g)) total += m.credits
  }
  return total
}

const dbaRemainingCredits = (student) => {
  const modules = activeModulesFor(student.matrix_no)
  let credits = 0
  for (const m of modules) {
    const g = studentGrade(student, m.code)
    if (!g || !isPass(g)) credits += m.credits
  }
  return credits
}

const dbaCourseCounts = (student) => {
  const modules = activeModulesFor(student.matrix_no)
  const prog = programmeProgress(student, modules)
  return { passed: modules.length - prog.remaining.length, remaining: prog.remaining.length }
}

const onGradeFiles = (e) => { gradeFiles.value = Array.from(e.target.files || []); gradePreview.value = null }

// Collapsed state for DBA students
const dbaCollapsed = ref({})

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

// Programme Progress follows the Exam Results filter (only filtered students shown)
const progressStudents = computed(() => {
  const ids = new Set(filteredExamRows.value.map(r => r.student_id))
  return (gradePreview.value?.students || []).filter(s => ids.has(s.matrix_no))
})

// Prerequisite map (normalized subject key -> [prerequisite keys]) from plan-file metadata
const prereqMap = computed(() => {
  const map = {}
  const modules = programmeModules(selectedProgramme.value)
  if (modules.length) {
    // Fed structure is authoritative for prerequisites; plan-file metadata is ignored.
    for (const m of modules) {
      if (m.prereq) {
        const keys = prereqKeysOf(m.prereq)
        if (keys.length) map[normalizeCodeKey(m.code)] = keys
      }
    }
  } else {
    for (const sm of (subjectsMeta.value || [])) {
      const keys = prereqKeysOf(sm.prereq)
      if (keys.length) map[normalizeCodeKey(sm.code)] = keys
    }
  }
  return map
})

// Manual Suggested Intake assignments: { [matrix_no]: { [code]: intakeLabel } }.
// Applied on top of the auto-pack in suggestIntakes (see suggestedMap).
const intakeOverrides = ref({})

// Per-student deleted subjects: { [matrix_no]: { [code]: true } }.
// Deleted rows show as null in Programme Progress with an undo button;
// Study Plan permanently excludes them.
const deletedSubjects = ref({})

const isSubjectDeleted = (matrixNo, code) => !!deletedSubjects.value[matrixNo]?.[code]

const toggleDeleteSubject = (matrixNo, code) => {
  const next = { ...deletedSubjects.value }
  if (!next[matrixNo]) next[matrixNo] = {}
  if (next[matrixNo][code]) {
    delete next[matrixNo][code]
  } else {
    next[matrixNo][code] = true
  }
  deletedSubjects.value = next
}

// Active modules for one student (fed structure minus per-student deletions)
const activeModulesFor = (matrixNo) => {
  const deleted = deletedSubjects.value[matrixNo] || {}
  return dbaModules.value.filter(m => !deleted[m.code])
}

// Row number for one subject in a student's visible module list
const rowNumber = (matrixNo, code) => activeModulesFor(matrixNo).findIndex(m => m.code === code) + 1

// Suggested intake per student per module code (for the selected programme structure),
// including manual overrides. Excludes per-student deleted subjects.
const suggestedMap = computed(() => {
  const map = {}
  if (gradePreview.value?.students?.length) {
    for (const s of gradePreview.value.students) {
      const modules = activeModulesFor(s.matrix_no)
      if (modules.length) {
        map[s.matrix_no] = suggestIntakes(s, modules, TERM_CREDIT_CAP, prereqMap.value, intakeOverrides.value[s.matrix_no] || {})
      }
    }
  }
  return map
})

// Auto-pack only (no overrides), used for the default dropdown option
const autoSuggestedMap = computed(() => {
  const map = {}
  if (gradePreview.value?.students?.length) {
    for (const s of gradePreview.value.students) {
      const modules = activeModulesFor(s.matrix_no)
      if (modules.length) {
        map[s.matrix_no] = suggestIntakes(s, modules, TERM_CREDIT_CAP, prereqMap.value)
      }
    }
  }
  return map
})

// Total credits assigned per intake per student (from the final, overridden map)
const intakeTotalsMap = computed(() => {
  const map = {}
  for (const s of (gradePreview.value?.students || [])) {
    const modules = activeModulesFor(s.matrix_no)
    const sug = suggestedMap.value[s.matrix_no] || {}
    const totals = {}
    for (const m of modules) {
      if (sug[m.code]) totals[sug[m.code]] = (totals[sug[m.code]] || 0) + m.credits
    }
    map[s.matrix_no] = totals
  }
  return map
})

// Dropdown choices for one subject: the next intakes, plus its auto/overridden
// intake if outside that window, in chronological order
const intakeOptionsFor = (matrixNo, code) => {
  const labels = new Set(INTAKE_OPTIONS)
  const auto = autoSuggestedMap.value[matrixNo]?.[code]
  if (auto) labels.add(auto)
  const current = intakeOverrides.value[matrixNo]?.[code]
  if (current) labels.add(current)
  return [...labels].sort((a, b) => termSortKey(a) - termSortKey(b))
}

const intakeOverloaded = (matrixNo, code) => {
  const label = suggestedMap.value[matrixNo]?.[code]
  if (!label) return false
  // Dissertation is always scheduled alone above the cap by design, so it never warns
  const mod = programmeModules(selectedProgramme.value).find(m => m.code === code)
  if (mod && /diss/i.test(`${mod.code} ${mod.name || ''}`)) return false
  return (intakeTotalsMap.value[matrixNo]?.[label] || 0) > TERM_CREDIT_CAP
}

// Warning text when a subject's prerequisite is scheduled in the same/later
// intake (only possible via a manual override; the auto-pack prevents it)
const intakePrereqWarning = (student, code) => {
  const sug = suggestedMap.value[student.matrix_no] || {}
  const mine = termSortKey(sug[code])
  if (!Number.isFinite(mine)) return ''
  const passedKeys = new Set((student.subjects || []).filter(x => x.grade && isPass(x.grade)).map(x => normalizeCodeKey(x.code)))
  const codeByKey = new Map(programmeModules(selectedProgramme.value).map(m => [normalizeCodeKey(m.code), m.code]))
  for (const pk of (prereqMap.value[normalizeCodeKey(code)] || [])) {
    if (passedKeys.has(pk)) continue
    const pcode = codeByKey.get(pk)
    if (pcode && termSortKey(sug[pcode]) >= mine) return `Prerequisite ${pcode} is not scheduled before this intake`
  }
  return ''
}

// Subject demand matrix: projected student counts per subject per upcoming intake,
// based on suggested intakes (with manual overrides) for progressStudents.
const subjectDemandMatrix = computed(() => {
  const modules = programmeModules(selectedProgramme.value)
  if (!modules.length) return null

  const intakeSet = new Set()
  for (const s of progressStudents.value) {
    const sug = suggestedMap.value[s.matrix_no] || {}
    for (const label of Object.values(sug)) {
      if (label) intakeSet.add(label)
    }
  }
  const intakes = [...intakeSet].sort((a, b) => termSortKey(a) - termSortKey(b))
  if (!intakes.length) return null

  const columns = modules.map(m => ({
    code: m.code,
    credits: m.credits,
    prereqKeys: prereqMap[normalizeCodeKey(m.code)] || [],
  }))

  const codeByKey = new Map(modules.map(m => [normalizeCodeKey(m.code), m.code]))

  const matrix = {}
  for (const intake of intakes) {
    matrix[intake] = {}
    for (const col of columns) {
      matrix[intake][col.code] = 0
    }
  }

  for (const s of progressStudents.value) {
    const sug = suggestedMap.value[s.matrix_no] || {}
    for (const [code, intake] of Object.entries(sug)) {
      if (intake && matrix[intake] && matrix[intake][code] !== undefined) {
        matrix[intake][code]++
      }
    }
  }

  return { intakes, columns, matrix, codeByKey, prereqMap }
})

// Dropdown handler: empty value restores the auto suggestion for that subject
const onIntakeOverride = (matrixNo, code, event) => {
  const label = event.target.value
  const next = { ...(intakeOverrides.value[matrixNo] || {}) }
  if (label) next[code] = label
  else delete next[code]
  intakeOverrides.value = { ...intakeOverrides.value, [matrixNo]: next }
}

const resetIntakeOverrides = (matrixNo) => {
  intakeOverrides.value = { ...intakeOverrides.value, [matrixNo]: {} }
}

// Study-plan modules from the uploaded plan file(s): code, name (from fed structures
// when available), credit hours and prerequisite as read from the file itself
const studyModules = computed(() => {
  const metaByKey = new Map()
  for (const sm of (subjectsMeta.value || [])) {
    const k = normalizeCodeKey(sm.code)
    if (!metaByKey.has(k)) metaByKey.set(k, sm)
  }
  const struct = programmeModules(selectedProgramme.value)
  if (struct.length) {
    // Fed structure is authoritative for sequence/names/credits AND prerequisites;
    // plan-file metadata is ignored when a fed programme structure exists.
    return struct.map(m => ({
      code: m.code,
      name: m.name,
      credits: m.credits,
      prereq: m.prereq || '',
    }))
  }
  return (subjectsMeta.value || []).map(sm => ({
    code: sm.code,
    name: sm.code,
    credits: sm.credits ?? 0,
    prereq: sm.prereq || '',
  }))
})

const TERM_ABBR = { January: 'JAN', March: 'MAR', 'May/Jun': 'MAY/JUN', August: 'AUG', October: 'OCT', September: 'SEP', November: 'NOV' }
const termHeading = (label) => {
  const parts = String(label).split(' ')
  const year = parts.pop()
  const month = parts.join(' ')
  return `${TERM_ABBR[month] || month.toUpperCase()} ${year}`
}

// Completed courses + per-term upcoming tables for one student, labelled by intake term only.
const buildStudyPlan = (student) => {
  const modules = activeModulesFor(student.matrix_no)
  const sug = suggestIntakes(student, modules, TERM_CREDIT_CAP, prereqMap.value, intakeOverrides.value[student.matrix_no] || {})
  const completed = []
  const terms = []
  const termIdxByLabel = new Map()
  for (const m of modules) {
    const g = studentGrade(student, m.code)
    if (g && isPass(g)) {
      completed.push({ ...m, grade: g })
      continue
    }
    const label = sug[m.code] || '—'
    if (!termIdxByLabel.has(label)) { termIdxByLabel.set(label, terms.length); terms.push({ label, subjects: [] }) }
    terms[termIdxByLabel.get(label)].subjects.push({ ...m, grade: g || '' })
  }
  const sumCr = (arr) => arr.reduce((a, m) => a + m.credits, 0)
  const completedTotal = sumCr(completed)
  terms.forEach(t => { t.total = sumCr(t.subjects) })
  terms.sort((a, b) => termSortKey(a.label) - termSortKey(b.label))
  const remainingTotal = terms.reduce((a, t) => a + t.total, 0)
  const overallTotal = completedTotal + remainingTotal
  return { completed, terms, completedTotal, overallTotal, remainingTotal }
}

// Download one student's study plan as PDF matching the on-screen document
// (single table: completed, per-term sections, overall total and remaining credits)
const downloadStudyPlanPdf = async (student) => {
  studyPdfBusy.value = student.matrix_no
  const plan = buildStudyPlan(student)
  const disclaimer = 'This study plan is designed for you to follow through for on-time graduation. Your request to change this plan or failure to adhere to this plan may cause delay in your graduation.'
  try {
    let jsPDF, autoTable
    try {
      jsPDF = (await import('jspdf')).default
      autoTable = (await import('jspdf-autotable')).default
    } catch (importError) {
      const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      const cell = 'border:1px solid #000;text-align:center;vertical-align:middle;padding:1px 4px;'
      const courseRows = (arr) => arr.map(m => `<tr style="height:17px;background:#fff;"><td style="${cell}">${esc(m.code)}</td><td style="${cell}">${esc(m.name)}</td><td style="${cell}">${esc(m.credits)}</td><td style="${cell}">${esc(m.prereq || '')}</td></tr>`).join('')
      const sectionCell = 'border-top:1px solid #000;border-bottom:1px solid #000;text-align:center;vertical-align:middle;padding:1px 4px;background:#C0C0C0;'
      const sectionRow = (label) => `<tr style="height:17px;background:#C0C0C0;"><td style="${sectionCell}border-left:1px solid #000;"></td><td style="${sectionCell}font-weight:bold;">${esc(label)}</td><td style="${sectionCell}"></td><td style="${sectionCell}border-right:1px solid #000;"></td></tr>`
      const totalRow = (total, grey = false) => `<tr style="height:17px;background:${grey ? '#C0C0C0' : '#fff'};"><td style="${cell}"></td><td style="${cell}font-weight:bold;">Total</td><td style="${cell}font-weight:bold;">${esc(total)}</td><td style="${cell}"></td></tr>`
      const summaryRow = (label, value) => `<tr style="height:18px;background:#C0C0C0;"><td style="${cell}"></td><td style="${cell}font-weight:bold;">${esc(label)}</td><td style="${cell}font-weight:bold;">${esc(value)}</td><td style="${cell}"></td></tr>`
      let rows = sectionRow('Course Completed') + courseRows(plan.completed) + totalRow(plan.completedTotal, !plan.terms.length)
      plan.terms.forEach((t, i) => { rows += sectionRow(termHeading(t.label)) + courseRows(t.subjects) + totalRow(t.total, i === plan.terms.length - 1) })
      rows += summaryRow('OVERALL TOTAL CREDITS', plan.overallTotal) + summaryRow('OVERALL REMAINING CREDITS', plan.remainingTotal)
      const w = window.open('', '_blank')
      if (!w) throw importError
      w.document.write(`<html><head><title>Study Plan</title><style>body{font-family:sans-serif;color:#000;}table{border-collapse:collapse;table-layout:fixed;width:676px;font-size:10px;}</style></head><body><div style="width:676px;margin:0 auto;"><h2 style="text-align:center;font-size:15px;">Study Plan</h2><div style="display:flex;justify-content:space-between;font-size:11px;"><div><div>NAME : ${esc((student.full_name || '-').toUpperCase())}</div><div>PROGRAMME : ${esc(selectedProgramme.value || '-')}</div></div><div>ID : ${esc(student.matrix_no)}</div></div><table style="margin-top:8px;"><colgroup><col style="width:166px"><col style="width:282px"><col style="width:99px"><col style="width:127px"></colgroup><thead><tr style="height:34px;background:#D7D7D7;"><th style="${cell}font-weight:bold;">Course Code</th><th style="${cell}font-weight:bold;">Course Name</th><th style="${cell}font-weight:bold;">Credit Hour</th><th style="${cell}font-weight:bold;">Pre-requisite (if any)</th></tr></thead><tbody>${rows}</tbody></table><p style="font-size:12px;margin-top:12px;">${esc(disclaimer)}</p></div></body></html>`)
      w.document.close()
      w.focus()
      w.print()
      return
    }
    const doc = new jsPDF({ unit: 'pt', format: 'a4' })
    const pageWidth = doc.internal.pageSize.getWidth()
    const tableWidth = 505.5
    const marginX = (pageWidth - tableWidth) / 2
    doc.setTextColor(0, 0, 0)
    doc.setFont('helvetica', 'bold')
    doc.setFontSize(11.25)
    doc.text('Study Plan', pageWidth / 2, 40, { align: 'center' })
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(8.25)
    doc.text(`NAME : ${(student.full_name || '-').toUpperCase()}`, marginX, 58)
    doc.text(`PROGRAMME : ${selectedProgramme.value || '-'}`, marginX, 72)
    doc.text(`ID : ${student.matrix_no}`, pageWidth - marginX, 58, { align: 'right' })
    const sectionCell = (content, side) => ({
      content,
      styles: {
        fillColor: [192, 192, 192], fontStyle: 'bold', halign: 'center', valign: 'middle',
        lineWidth: { top: 0.75, bottom: 0.75, left: side === 'left' ? 0.75 : 0, right: side === 'right' ? 0.75 : 0 },
      },
    })
    const sectionRow = (label) => [sectionCell('', 'left'), sectionCell(label, 'middle'), sectionCell('', 'middle'), sectionCell('', 'right')]
    const courseRow = (m) => [m.code, m.name, String(m.credits), m.prereq || '']
    const labelRow = (label, value, grey = false) => {
      const styles = { fontStyle: 'bold', halign: 'center', valign: 'middle', ...(grey ? { fillColor: [192, 192, 192] } : {}) }
      return [
        { content: '', styles },
        { content: label, styles },
        { content: String(value), styles },
        { content: '', styles },
      ]
    }
    const body = []
    body.push(sectionRow('Course Completed'))
    plan.completed.forEach(m => body.push(courseRow(m)))
    body.push(labelRow('Total', plan.completedTotal, !plan.terms.length))
    plan.terms.forEach((t, i) => {
      body.push(sectionRow(termHeading(t.label)))
      t.subjects.forEach(m => body.push(courseRow(m)))
      body.push(labelRow('Total', t.total, i === plan.terms.length - 1))
    })
    body.push(labelRow('OVERALL TOTAL CREDITS', plan.overallTotal, true))
    body.push(labelRow('OVERALL REMAINING CREDITS', plan.remainingTotal, true))
    autoTable(doc, {
      startY: 84,
      margin: { left: marginX, right: marginX },
      tableWidth: 505.5,
      head: [['Course Code', 'Course Name', 'Credit Hour', 'Pre-requisite (if any)']],
      body,
      theme: 'grid',
      styles: { fontSize: 7.5, cellPadding: 2.2, lineWidth: 0.75, lineColor: [0, 0, 0], textColor: [0, 0, 0], halign: 'center', valign: 'middle' },
      headStyles: { fillColor: [215, 215, 215], fontStyle: 'bold', halign: 'center', valign: 'middle', minCellHeight: 25 },
      columnStyles: { 0: { cellWidth: 124.5 }, 1: { cellWidth: 211.5 }, 2: { cellWidth: 74.25 }, 3: { cellWidth: 95.25 } },
    })
    const finalY = doc.lastAutoTable?.finalY || 84
    doc.setFont('helvetica', 'normal')
    doc.setFontSize(9)
    doc.text(doc.splitTextToSize(disclaimer, tableWidth), marginX, finalY + 20)
    doc.save(`StudyPlan_${student.matrix_no}.pdf`)
  } catch (e) {
    compareError.value = 'Failed to generate study plan PDF: ' + (e.message || e)
  } finally {
    studyPdfBusy.value = ''
  }
}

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
    // Capture grade-file subjects as fallback programme structure (no credits/prereq
    // available from grade files; plan-file metadata takes precedence when present)
    const existing = new Map()
    for (const sm of (subjectsMeta.value || [])) existing.set(normalizeCodeKey(sm.code), sm)
    for (const s of (data.students || [])) {
      for (const sub of (s.subjects || [])) {
        const k = normalizeCodeKey(sub.code)
        if (!existing.has(k)) existing.set(k, { code: sub.code, credits: null, prereq: '' })
      }
    }
    subjectsMeta.value = Array.from(existing.values())
    planPreviewTab.value = 'results'
  } catch (e) {
    compareError.value = e.message || 'Failed to preview grade file.'
  } finally {
    gradeUploading.value = false
  }
}

const onPlanFiles = (e) => { planFiles.value = Array.from(e.target.files || []); planPreview.value = null; compareResults.value = null; subjectsMeta.value = []; compareError.value = '' }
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

// Extract all unique intake markers from planned subjects in comparison results
const allIntakeMarkers = computed(() => {
  if (!compareResults.value?.rows) return []
  const markers = new Set()
  for (const r of compareResults.value.rows) {
    for (const p of (r.planned || [])) {
      if (p.marker) markers.add(String(p.marker).trim())
    }
  }
  return [...markers].sort()
})

// Normalize intake markers to group by intake period (e.g., "8/24" and "08/24" -> "8/24")
const normalizeIntakeMarker = (marker) => {
  const m = String(marker).trim().match(/^(\d{1,2})\/(\d{2,4})$/)
  if (!m) return marker
  const month = parseInt(m[1], 10)
  const year = m[2].length === 2 ? 2000 + parseInt(m[2], 10) : parseInt(m[2], 10)
  return `${month}/${year % 100}`
}

// Group raw markers by normalized intake, return array of { label, rawMarkers, display }
const intakeGroups = computed(() => {
  const groups = new Map()
  for (const raw of allIntakeMarkers.value) {
    const norm = normalizeIntakeMarker(raw)
    if (!groups.has(norm)) groups.set(norm, { norm, rawMarkers: [], display: '' })
    groups.get(norm).rawMarkers.push(raw)
  }
  const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']
  const result = []
  for (const [norm, g] of groups) {
    const [m, y] = norm.split('/').map(x => parseInt(x, 10))
    g.display = `${monthNames[m - 1] || m} 20${y}`
    result.push(g)
  }
  result.sort((a, b) => {
    const [ma, ya] = a.norm.split('/').map(x => parseInt(x, 10))
    const [mb, yb] = b.norm.split('/').map(x => parseInt(x, 10))
    return (ya * 12 + ma) - (yb * 12 + mb)
  })
  return result
})

// Auto-detect the most recent intake (next upcoming term)
const autoDetectedIntakeGroup = computed(() => {
  if (!intakeGroups.value.length) return ''
  // Return the last (most recent/future) intake group
  return intakeGroups.value[intakeGroups.value.length - 1].norm
})

// Subject demand for the auto-detected intake
const subjectDemand = computed(() => {
  if (!compareResults.value?.rows) return []
  const norm = autoDetectedIntakeGroup.value
  if (!norm) return []
  const group = intakeGroups.value.find(g => g.norm === norm)
  if (!group) return []
  const rawSet = new Set(group.rawMarkers)
  const demand = new Map()
  for (const r of compareResults.value.rows) {
    for (const p of (r.planned || [])) {
      if (p.marker && rawSet.has(String(p.marker).trim())) {
        const key = p.code
        // Use credits from the planned subject data (p.credits from comparison)
        if (!demand.has(key)) demand.set(key, { code: p.code, credits: p.credits || 0, count: 0 })
        demand.get(key).count++
      }
    }
  }
  return [...demand.values()].sort((a, b) => b.count - a.count)
})

// Totals for subject demand
const subjectDemandTotals = computed(() => {
  let totalStudents = 0, totalCredits = 0
  for (const s of subjectDemand.value) {
    totalStudents += s.count
    totalCredits += s.count * s.credits
  }
  return { subjects: subjectDemand.value.length, students: totalStudents, credits: totalCredits }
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
    subjectsMeta.value = data.subjects_meta || []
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
    subjectsMeta.value = data.subjects_meta || subjectsMeta.value

    // Auto-save to load history after successful comparison (no prompt)
    if (data?.rows?.length) {
      const autoName = `Plan vs Actual — ${new Date().toLocaleDateString()} ${new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
      saveToLoadHistory(autoName)
    }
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

const loadLoadHistories = async () => {
  loadingHistories.value = true
  try {
    const token = localStorage.getItem('token')
    const res = await fetch(import.meta.env.VITE_API_BASE_URL + '/api/admin/load-histories', {
      method: 'GET',
      headers: {
        'Accept': 'application/json',
        Authorization: token ? `Bearer ${token}` : '',
      },
    })
    if (!res.ok) throw new Error('Failed to load history')
    const data = await res.json()
    loadHistories.value = data.histories || []
  } catch (e) {
    loadHistories.value = []
  } finally {
    loadingHistories.value = false
  }
}
onMounted(async () => {
  await loadLoadHistories()
  if (route.query.reload) {
    try {
      const token = localStorage.getItem('token')
      const res = await fetch(import.meta.env.VITE_API_BASE_URL + `/api/admin/load-histories/${route.query.reload}`, {
        method: 'GET',
        headers: {
          'Accept': 'application/json',
          Authorization: token ? `Bearer ${token}` : '',
        },
      })
      if (!res.ok) throw new Error('Failed to load history for reload')
      const data = await res.json()
      if (data?.history) {
        reloadFromHistory(data.history)
        // clear the reload query param without triggering navigation
        history.replaceState(null, '', route.path)
      }
    } catch (e) {
      compareError.value = e.message || 'Failed to reload comparison.'
    }
  }
})

const saveToLoadHistory = async (nameOverride) => {
  if (!compareResults.value?.rows) return
  savingHistory.value = true
  try {
    const token = localStorage.getItem('token')
    const name = nameOverride || newHistoryName.value.trim() || 'Untitled Comparison'
    const res = await fetch(import.meta.env.VITE_API_BASE_URL + '/api/admin/load-histories', {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        Authorization: token ? `Bearer ${token}` : '',
      },
      body: JSON.stringify({
        name: name,
        grade_file_name: gradeFiles.value.map(f => f.name).join(', ') || null,
        plan_file_name: planFiles.value.map(f => f.name).join(', ') || null,
        selected_programme: selectedProgramme.value || null,
        compare_results: compareResults.value,
        grade_preview: gradePreview.value || null,
        intake_overrides: intakeOverrides.value,
      }),
    })
    if (!res.ok) {
      const errData = await res.json().catch(() => ({}))
      throw new Error(errData?.error || errData?.message || 'Failed to save to history')
    }
    showSaveHistoryDialog.value = false
    newHistoryName.value = ''
    await loadLoadHistories()
    compareError.value = ''
  } catch (e) {
    compareError.value = e.message || 'Failed to save to load history.'
  } finally {
    savingHistory.value = false
  }
}

const reloadFromHistory = (history) => {
  if (!history) return
  compareResults.value = history.compare_results || null
  gradePreview.value = history.grade_preview || null
  subjectsMeta.value = (history.compare_results?.subjects_meta) || []
  selectedProgramme.value = history.selected_programme || ''
  intakeOverrides.value = history.intake_overrides || {}
  compareError.value = ''
}

const deleteLoadHistory = async (id) => {
  if (!window.confirm('Delete this saved comparison?')) return
  try {
    const token = localStorage.getItem('token')
    await fetch(import.meta.env.VITE_API_BASE_URL + `/api/admin/load-histories/${id}`, {
      method: 'DELETE',
      headers: {
        'Accept': 'application/json',
        Authorization: token ? `Bearer ${token}` : '',
      },
    })
    await loadLoadHistories()
  } catch (e) {
    compareError.value = e.message || 'Failed to delete history.'
  }
}

const formatDate = (iso) => {
  if (!iso) return '-'
  try {
    return new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })
  } catch {
    return iso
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
    const ws = wb.addWorksheet('Students Enrollment Comparison')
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

    // Grade Results sheet (all students; the Exam Results UI filter/sort does not affect the report)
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
      for (const r of [...examRows.value].sort((a, b) => a.student_id.localeCompare(b.student_id))) {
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

// Open mailto: draft for selected students in the current filter
const openMailtoDraft = () => {
  const rows = emailSelectedRows.value
  if (!rows.length) return
  const emails = rows.map(r => `${r.student_id}@student.newinti.edu.my`).join(',')
  const subject = encodeURIComponent(emailSubject.value.trim() || 'Study Plan vs Enrollment')
  const body = encodeURIComponent(emailBody.value.trim())
  window.location.href = `mailto:${emails}?subject=${subject}&body=${body}`
}
</script>

<template>
  <div>
    <PageHeader title="Plan vs Actual Comparison" description="Compare study plan vs TCMS enrolment. Upload all intake study plan files plus the TCMS actual enrolment list to see which students enrolled and which subjects they took." />

    <!-- Upload & Preview (full width, no outer card) -->
    <div id="section-upload" class="mt-4 scroll-mt-4">
      <!-- File uploads -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="border border-slate-200 rounded-lg p-3 space-y-2 bg-white">
          <div class="font-medium text-sm text-slate-900">Step 1 — Plan Files (Study Plan, multiple intakes)</div>
          <div class="flex flex-wrap items-center gap-2">
            <input type="file" accept=".xlsx,.xls,.xlsm,.csv" multiple @change="onPlanFiles" class="text-sm" />
            <button @click="doPlanPreview" :disabled="!planFiles.length || planUploading" class="px-3 py-1.5 bg-slate-800 text-white rounded text-sm disabled:opacity-40">{{ planUploading ? 'Parsing...' : 'Upload & Preview' }}</button>
          </div>
          <div class="text-xs text-slate-500">Upload all intake study plans (e.g. 2022-2023, 2024, 2025-2026). Merged by matric no. Any non-empty cell counts as planned (marker shown in brackets); Graduated/Withdrawn/Deferred students excluded.</div>
          <div v-if="planFiles.length" class="text-xs text-slate-600">{{ planFiles.length }} file(s): {{ planFiles.map(f => f.name).join(', ') }}</div>
        </div>
        <div class="border border-slate-200 rounded-lg p-3 space-y-2 bg-white">
          <div class="font-medium text-sm text-slate-900">Step 2 — Actual File (Enrolment)</div>
          <div class="flex flex-wrap items-center gap-2">
            <input type="file" accept=".xlsx,.xls,.xlsm,.csv" @change="onActualFile" class="text-sm" />
            <button @click="doActualPreview" :disabled="!actualFile || actualUploading" class="px-3 py-1.5 bg-slate-800 text-white rounded text-sm disabled:opacity-40">{{ actualUploading ? 'Parsing...' : 'Upload & Preview' }}</button>
          </div>
          <div class="text-xs text-slate-500">Enrolment list: student_id/subject_code or List of Students with Courses format.</div>
        </div>
      </div>

      <div class="border border-slate-200 rounded-lg p-3 space-y-2 mt-4 bg-white">
        <div class="font-medium text-sm text-slate-900">Step 3 — Grade File(s) (Optional, Exam Results)</div>
        <div class="flex flex-wrap items-center gap-2">
          <input type="file" accept=".xlsx,.xls,.csv,.txt" multiple @change="onGradeFiles" class="text-sm" />
          <button @click="doGradePreview" :disabled="!gradeFiles.length || gradeUploading" class="px-3 py-1.5 bg-slate-800 text-white rounded text-sm disabled:opacity-40">{{ gradeUploading ? 'Parsing...' : 'Upload & Preview' }}</button>
        </div>
        <div class="flex flex-wrap items-center gap-2 mt-2">
          <label class="text-xs text-slate-600">Programme:</label>
          <select v-model="selectedProgramme" class="text-xs border border-slate-200 rounded px-2 py-1 bg-white min-w-[280px]">
            <option value="">Select programme...</option>
            <option v-for="p in PROGRAMMES" :key="p.code" :value="p.code">{{ p.code }} — {{ p.name }} ({{ p.level }})</option>
          </select>
          <span v-if="selectedProgramme" class="text-xs px-2 py-0.5 rounded bg-indigo-100 text-indigo-700 font-medium">{{ PROGRAMMES.find(x => x.code === selectedProgramme)?.level || 'UG' }}</span>
        </div>
        <div class="text-xs text-slate-500">TCMS Analysis of Student Grades export. Pass/Fail is based on the GRADE LETTER (score is reference only). Level auto-set from programme. Students without grades show as "No Result Yet".</div>
        <div v-if="gradeFiles.length" class="text-xs text-slate-600">{{ gradeFiles.length }} file(s): {{ gradeFiles.map(f => f.name).join(', ') }}</div>
      </div>

      <!-- Individual previews (toggleable) - shown after upload -->
      <div v-if="planPreview || actualPreview || gradePreview" class="space-y-3 mt-4 pt-4 border-t border-slate-200">
        <div class="flex gap-2">
          <button @click="planPreviewTab = 'plan'" :class="planPreviewTab==='plan' ? 'bg-blue-900 text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-3 py-1 rounded text-sm">Plan Preview</button>
          <button @click="planPreviewTab = 'actual'" :class="planPreviewTab==='actual' ? 'bg-blue-900 text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-3 py-1 rounded text-sm">Actual Preview</button>
          <button v-if="gradePreview" @click="planPreviewTab = 'results'" :class="planPreviewTab==='results' ? 'bg-blue-900 text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-3 py-1 rounded text-sm">Results Preview</button>
        </div>

        <div v-if="planPreviewTab === 'plan' && planPreview" class="bg-white border border-slate-200 rounded-lg p-3 overflow-auto max-h-[15rem]">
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

        <div v-if="planPreviewTab === 'actual' && actualPreview" class="bg-white border border-slate-200 rounded-lg p-3 overflow-auto max-h-[15rem]">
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

        <div v-if="planPreviewTab === 'results' && gradePreview" class="bg-white border border-slate-200 rounded-lg p-3 overflow-auto max-h-[15rem]">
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

      <!-- Study Plan vs Actual Enrollment (moved above summary cards) -->
      <div v-if="compareResults" id="section-compare" class="mt-4 -mx-4 lg:-mx-6 scroll-mt-4">
        <div class="bg-slate-900 px-4 py-4">
          <h2 class="font-semibold text-white">Study Plan vs Actual Enrollment</h2>
        </div>
        <div class="p-4 space-y-4 bg-white">
        <!-- Summary cards -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-8 gap-3">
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
    
          <div class="overflow-auto border border-#99CCFF rounded text-[12px] font-sans max-h-[40rem]">
            <table class="w-full border-collapse text-[12px]" style="table-layout: fixed;">
              <thead>
                <tr class="style1" style="height: 17px; background-color: #99CCFF;">
                  <th class="px-2 py-1 border border-slate-300 text-left w-8" style="font-weight: bold; font-size: 11px;">#</th>
                  <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Student ID</th>
                  <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Name</th>
                  <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Planned (Study Plan)</th>
                 <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Enrolled (TCMS)</th>
                  <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, idx) in filteredRows" :key="r.student_id" class="style1" style="height: 17px;">
                  <td class="px-2 py-1 border border-slate-300 text-slate-400 text-center text-[11px]">{{ idx + 1 }}</td>
                  <td class="px-2 py-1 border border-slate-300 font-medium whitespace-nowrap text-[11px]">{{ r.student_id }}</td>
                  <td class="px-2 py-1 border border-slate-300 text-slate-900 text-[11px]">{{ r.student_name || '-' }}</td>
                  <td class="px-2 py-1 border border-slate-300">
                    <div v-if="(r.planned||[]).length" class="flex flex-wrap gap-1">
                      <span v-for="(c,i) in r.planned" :key="i" :class="r.matched?.includes(c.code) ? 'bg-emerald-100 border-emerald-200 text-emerald-800' : 'bg-amber-100 border-amber-200 text-amber-800'" class="inline-block px-1.5 py-0.5 border rounded text-[10px]">{{ c.code }}{{ c.marker ? ' (' + c.marker + ')' : '' }}</span>
                    </div>
                    <span v-else class="text-slate-400 text-[10px]">—</span>
                  </td>
                  <td class="px-2 py-1 border border-slate-300">
                    <div v-if="(r.taken||[]).length" class="flex flex-wrap gap-1">
                      <span v-for="(c,i) in r.taken" :key="i" :class="r.matched?.includes(c.code) ? 'bg-emerald-100 border-emerald-200 text-emerald-800' : 'bg-red-100 border-red-200 text-red-700'" class="inline-block px-1.5 py-0.5 border rounded text-[10px]">{{ c.code }}</span>
                    </div>
                    <span v-else class="text-red-500 font-medium text-[10px]">—</span>
                  </td>
                  <td class="px-2 py-1 border border-slate-300">
                    <span v-if="rowStatus(r) === 'not_enrolled'" class="inline-block px-2 py-0.5 rounded text-[10px] bg-red-100 text-red-700 font-medium border border-red-300">Not Enrolled</span>
                    <span v-else-if="rowStatus(r) === 'enrolled'" class="inline-block px-2 py-0.5 rounded text-[10px] bg-emerald-100 text-emerald-700 font-medium border border-emerald-300">Enrolled</span>
                    <span v-else-if="rowStatus(r) === 'enrolled_extra'" class="inline-block px-2 py-0.5 rounded text-[10px] bg-cyan-100 text-cyan-700 font-medium border border-cyan-300">Enrolled + Extra ({{ r.taken_not_planned?.length ?? 0 }})</span>
                    <span v-else-if="rowStatus(r) === 'partial'" class="inline-block px-2 py-0.5 rounded text-[10px] bg-amber-100 text-amber-700 font-medium border border-amber-300">Partial ({{ r.planned_not_taken?.length ?? 0 }})</span>
                    <span v-else-if="rowStatus(r) === 'extra'" class="inline-block px-2 py-0.5 rounded text-[10px] bg-blue-100 text-blue-700 font-medium border border-blue-300">Extra</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <div v-else class="text-sm text-slate-500">No students match this filter.</div>

        <!-- Subject Demand (inline at bottom of Plan vs Actual) -->
        <div v-if="intakeGroups.length" class="mt-6 pt-4 border-t border-slate-200">
          <div class="text-sm text-slate-600 mb-3">
            Projected class sizes for the next upcoming intake (auto-detected: <span class="font-medium">{{ intakeGroups.length ? intakeGroups[intakeGroups.length - 1].display : '—' }}</span>).
          </div>
          <div v-if="subjectDemand.length" class="overflow-auto border border-slate-200 rounded text-[12px] font-sans max-h-[30rem]">
            <table class="w-full border-collapse text-[12px]" style="table-layout: fixed;">
              <thead>
                <tr class="style1" style="height: 17px; background-color: #99CCFF;">
                  <th class="px-2 py-1 border border-slate-300 text-left w-8" style="font-weight: bold; font-size: 11px;">#</th>
                  <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Subject Code</th>
                  <th class="px-2 py-1 border border-slate-300 text-center" style="font-weight: bold; font-size: 11px;">Credits</th>
                  <th class="px-2 py-1 border border-slate-300 text-center" style="font-weight: bold; font-size: 11px;">Projected Students</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(s, idx) in subjectDemand" :key="s.code" class="style1" style="height: 17px;">
                  <td class="px-2 py-1 border border-slate-300 text-slate-400 text-center text-[11px]">{{ idx + 1 }}</td>
                  <td class="px-2 py-1 border border-slate-300 font-medium whitespace-nowrap text-[11px]">{{ s.code }}</td>
                  <td class="px-2 py-1 border border-slate-300 text-center text-[11px]">{{ s.credits }}</td>
                  <td class="px-2 py-1 border border-slate-300 text-center text-[11px] font-semibold">{{ s.count }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-else class="text-sm text-slate-500">No planned subjects found for the upcoming intake.</div>
        </div>
        </div>
      </div>

      <!-- Email Draft (mailto:) for filtered comparison students -->
      <div v-if="compareResults" id="section-email-draft" class="mt-4 -mx-4 lg:-mx-6 scroll-mt-4">
        <div class="bg-slate-900 px-4 py-4 flex items-center justify-between gap-4">
          <h2 class="font-semibold text-white">Email Draft</h2>
          <span class="text-xs text-slate-300">{{ emailDraftRows.length }} student(s) in current filter</span>
        </div>
        <div class="p-4 space-y-4 bg-white">
          <div v-if="emailDraftRows.length" class="space-y-3">
            <div class="text-sm text-slate-600">
              Select a status group, pick recipients, edit the subject/body, then click to open a draft in your default mail client (Outlook Web/Desktop). Review and send.
            </div>
            <!-- Status filter buttons (only the three actionable groups) -->
            <div class="flex flex-wrap items-center gap-2">
              <button @click="emailDraftFilter = 'not_enrolled'" :class="emailDraftFilter==='not_enrolled' ? 'bg-red-600 text-white' : 'bg-white text-red-700 border border-red-200'" class="px-3 py-1 rounded text-xs">Not Enrolled ({{ filterCounts.not_enrolled }})</button>
              <button @click="emailDraftFilter = 'partial'" :class="emailDraftFilter==='partial' ? 'bg-amber-500 text-white' : 'bg-white text-amber-700 border border-amber-200'" class="px-3 py-1 rounded text-xs">Partial ({{ filterCounts.partial }})</button>
              <button @click="emailDraftFilter = 'enrolled_extra'" :class="emailDraftFilter==='enrolled_extra' ? 'bg-cyan-600 text-white' : 'bg-white text-cyan-700 border border-cyan-200'" class="px-3 py-1 rounded text-xs">Enrolled + Extra courses ({{ filterCounts.enrolled_extra }})</button>
            </div>

            <!-- Per-student selection panel -->
            <details class="group border border-slate-200 rounded-lg bg-slate-100">
              <summary class="flex items-center justify-between p-3 cursor-pointer list-none bg-slate-200 border-b border-slate-300 rounded-t-lg">
                <span class="font-medium text-slate-900">Recipients ({{ emailSelectedRows.length }} / {{ emailDraftRows.length }} selected)</span>
                <span class="text-xs text-slate-600">Click to expand</span>
              </summary>
              <div class="p-3 space-y-2 border-t border-slate-200 max-h-96 overflow-y-auto">
                <div class="flex items-center gap-2 text-xs text-slate-600">
                  <input type="checkbox" :checked="emailSelectedRows.length === emailDraftRows.length && emailDraftRows.length > 0" :indeterminate="emailSelectedRows.length > 0 && emailSelectedRows.length < emailDraftRows.length" @change="toggleEmailSelectAll($event.target.checked)" class="w-4 h-4 accent-indigo-600" />
                  <label class="cursor-pointer">Select all / Deselect all</label>
                </div>
                <div v-for="s in emailDraftRows" :key="s.student_id" class="flex items-start gap-2 p-2 bg-white border border-slate-200 rounded">
                  <input type="checkbox" :checked="emailSelectedIds.has(s.student_id)" @change="toggleEmailSelectOne(s.student_id, $event.target.checked)" class="w-4 h-4 mt-0.5 accent-indigo-600 flex-shrink-0" />
                  <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 text-sm">
                      <span class="font-bold text-slate-900 whitespace-nowrap">{{ s.student_id }}</span>
                      <span class="font-bold text-slate-700 truncate">{{ s.student_name || '-' }}</span>
                    </div>
                    <div class="text-xs text-slate-600 mt-0.5">{{ s.issue }}</div>
                  </div>
                </div>
              </div>
            </details>

            <div class="font-bold text-slate-900 mb-1">Add a subject</div>
            <input v-model="emailSubject" type="text" placeholder="Subject" class="w-full px-3 py-2 border border-slate-200 rounded text-sm bg-white" />
            <textarea v-model="emailBody" rows="10" placeholder="Body (plain text)" class="w-full px-3 py-2 border border-slate-200 rounded text-sm bg-white font-mono text-xs" />
            <div class="flex flex-wrap items-center gap-2">
              <button @click="openMailtoDraft" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700 disabled:opacity-40" :disabled="!emailSelectedRows.length">
                Open Draft in Mail Client
              </button>
              <span class="text-xs text-slate-500 ml-2">Recipients: {{ emailSelectedRows.length }} student(s)</span>
            </div>
          </div>
          <div v-else class="text-sm text-slate-500">No students match the selected filter.</div>
        </div>
      </div>

      <!-- Progress bar -->
      <div v-if="comparing" class="space-y-2">
        <div class="w-full bg-slate-200 rounded-full h-2.5 overflow-hidden">
          <div class="bg-blue-600 h-2.5 rounded-full animate-pulse" style="width: 100%"></div>
        </div>
        <div class="text-xs text-slate-500 text-center">Merging plan files, parsing TCMS data, and comparing {{ planPreview?.summary?.students ?? 0 }} students...</div>
      </div>

      <!-- Exam Results -->
      <div v-if="gradePreview" id="section-exam" class="mt-4 -mx-4 lg:-mx-6 scroll-mt-4">
        <div class="bg-slate-900 px-4 py-2.5 flex items-center flex-wrap gap-2">
          <h2 class="font-semibold text-white">Exam Results</h2>
          <span class="text-xs px-2 py-0.5 rounded bg-white/15 text-white font-medium">{{ examLevel }}</span>
          <div class="inline-flex rounded-lg border border-white/30 overflow-hidden">
            <button @click="selectedProgramme = 'DIB-ODL'" :class="examLevel==='UG' ? 'bg-white text-slate-900 font-medium' : 'bg-transparent text-white hover:bg-white/10'" class="px-4 py-2 text-sm">Undergraduate</button>
            <button @click="selectedProgramme = 'MBA-ODL'" :class="examLevel==='PG' ? 'bg-white text-slate-900 font-medium' : 'bg-transparent text-white hover:bg-white/10'" class="px-4 py-2 text-sm">Postgraduate</button>
          </div>
          <span class="ml-auto text-xs text-slate-300">{{ gradePreview.summary?.session || '' }} · {{ gradePreview.summary?.program || '' }} · {{ gradePreview.summary?.students ?? 0 }} student(s) with grades</span>
        </div>
        <div class="p-4 space-y-4 bg-white">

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
          <table class="min-w-full text-xs table-fixed">
            <colgroup>
              <col class="w-1/4" />
              <col class="w-1/4" />
              <col class="w-1/4" />
              <col class="w-1/4" />
            </colgroup>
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
               <tr v-if="examLevel === 'PG'" class="bg-emerald-50">
                 <td class="px-3 py-1.5 font-medium">S</td>
                 <td class="px-3 py-1.5">Satisfactory</td>
                 <td class="px-3 py-1.5">—</td>
                 <td class="px-3 py-1.5"><span class="inline-block px-2 py-0.5 rounded text-xs bg-emerald-100 text-emerald-700 font-medium">Pass</span></td>
               </tr>
               <tr v-if="examLevel === 'PG'" class="bg-red-50">
                 <td class="px-3 py-1.5 font-medium text-red-700">U</td>
                 <td class="px-3 py-1.5 text-red-700">Unsatisfactory</td>
                 <td class="px-3 py-1.5 text-red-700">—</td>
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
        <div v-if="filteredExamRows.length" class="overflow-auto border border-#99CCFF rounded text-[12px] font-sans max-h-[40rem]">
          <table class="w-full border-collapse text-[12px]" style="table-layout: fixed;">
            <thead>
              <tr class="style1" style="height: 17px; background-color: #99CCFF;">
                <th class="px-2 py-1 border border-slate-300 text-left w-8" style="font-weight: bold; font-size: 11px;">#</th>
                <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Student ID</th>
                <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Name</th>
                <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">CGPA</th>
                <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Subjects (Grade)</th>
                <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Result</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(r, idx) in filteredExamRows" :key="r.student_id" class="style1" style="height: 17px;">
                <td class="px-2 py-1 border border-slate-300 text-slate-400 text-center text-[11px]">{{ idx + 1 }}</td>
                <td class="px-2 py-1 border border-slate-300 font-medium whitespace-nowrap text-[11px]">{{ r.student_id }}</td>
                <td class="px-2 py-1 border border-slate-300 text-slate-900 text-[11px]">{{ r.student_name || '-' }}</td>
                <td class="px-2 py-1 border border-slate-300 text-center text-[11px]">{{ r.cgpa ?? '-' }}</td>
                <td class="px-2 py-1 border border-slate-300">
                  <div v-if="(r.subjects||[]).length" class="flex flex-wrap gap-1">
                    <span v-for="(s,i) in r.subjects" :key="i" :class="isPass(s.grade) ? 'bg-emerald-100 border-emerald-200 text-emerald-800' : 'bg-red-100 border-red-200 text-red-700'" class="inline-block px-1.5 py-0.5 border rounded text-[10px]">{{ s.code }} {{ s.grade }} · {{ isPass(s.grade) ? 'Pass' : 'Fail' }}</span>
                  </div>
                  <span v-else class="text-slate-400 text-[10px]">—</span>
                </td>
                <td class="px-2 py-1 border border-slate-300">
                  <template v-if="r.status === 'pass' || r.status === 'fail'">
                    <span :class="r.status === 'fail' ? 'bg-red-100 text-red-700 border border-red-300' : 'bg-emerald-100 text-emerald-700 border border-emerald-300'" class="inline-block px-2 py-0.5 rounded text-[10px] font-medium">{{ (r.subjects||[]).filter(s => isPass(s.grade)).length }}/{{ (r.subjects||[]).length }} passed</span>
                  </template>
                  <span v-else-if="r.status === 'no_result'" class="inline-block px-2 py-0.5 rounded text-[10px] bg-slate-100 text-slate-600 font-medium border border-slate-300">No Result Yet</span>
                  <span v-else-if="r.status === 'extra'" class="inline-block px-2 py-0.5 rounded text-[10px] bg-blue-100 text-blue-700 font-medium border border-blue-300">Extra</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="text-sm text-slate-500">No students match this filter.</div>
        <div class="text-xs text-slate-500">Showing {{ filteredExamRows.length }} of {{ examRows.length }}. Green = pass, red = fail (F). "No Result Yet" = student in plan/TCMS without grades. "Extra" = in grade file but not in plan/TCMS.</div>

        </div>
      </div>

       <!-- Programme Progress (University-style transcript) -->
      <div v-if="gradePreview && programmeModules(selectedProgramme).length" id="section-progress" class="mt-4 -mx-4 lg:-mx-6 scroll-mt-4">
          <div class="bg-slate-900 px-4 py-4">
            <h3 class="font-semibold text-white">{{ selectedProgramme ? selectedProgramme + ' Programme Progress' : 'Programme Progress' }}</h3>
          </div>
          <div class="p-4 space-y-6 bg-white">
          <div v-if="!progressStudents.length" class="text-sm text-slate-500">No students match this filter.</div>
          <div v-for="s in progressStudents" :key="s.matrix_no" class="bg-white border border-#99CCFF rounded overflow-hidden text-[12px] font-sans">
            <!-- Student header with collapse toggle -->
            <div class="bg-slate-200 border-b border-slate-300 px-3 py-1.5 flex items-center justify-between gap-4 cursor-pointer hover:bg-slate-300" @click="dbaCollapsed[s.matrix_no] = !dbaCollapsed[s.matrix_no]">
              <div class="min-w-0 flex-1">
                <div class="font-semibold text-slate-900 text-sm truncate">{{ s.matrix_no }} — {{ s.full_name || '-' }}</div>
                <div class="text-[11px] text-slate-700">{{ selectedProgramme ? selectedProgramme : 'Plan' }} Programme</div>
              </div>
              <div class="text-right whitespace-nowrap flex-shrink-0">
                <div class="text-[11px] text-slate-700">Total Credits: {{ dbaRemaining[s.matrix_no]?.totalCredits ?? 0 }}</div>
                <div class="text-[11px] font-medium text-slate-900">
                  Passed: {{ dbaPassedCredits(s) }} cr
                  <span class="mx-1">|</span>
                  Remaining: {{ dbaRemainingCredits(s) }} cr
                </div>
                <div class="text-[11px] text-slate-700">
                  Courses Passed: {{ dbaCourseCounts(s).passed }}
                  <span class="mx-1">|</span>
                  Courses Remaining: {{ dbaCourseCounts(s).remaining }}
                </div>
              </div>
              <button v-if="intakeOverrides[s.matrix_no] && Object.keys(intakeOverrides[s.matrix_no]).length" @click.stop="resetIntakeOverrides(s.matrix_no)" class="px-2 py-1 rounded bg-red-600 hover:bg-red-700 transition-colors flex-shrink-0 text-[11px] font-semibold text-white shadow-sm" title="Clear manual intake assignments for this student">Reset intake</button>
              <button class="p-1 rounded hover:bg-white/50 transition-colors flex-shrink-0" @click.stop="dbaCollapsed[s.matrix_no] = !dbaCollapsed[s.matrix_no]" :title="dbaCollapsed[s.matrix_no] ? 'Collapse' : 'Expand'">
                <svg class="w-4 h-4 text-slate-600" :class="{ 'rotate-180': dbaCollapsed[s.matrix_no] }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
              </button>
            </div>
            <div v-show="dbaCollapsed[s.matrix_no]" class="overflow-x-auto">
              <table class="w-full border-collapse text-[12px]" style="table-layout: fixed;">
                <colgroup>
                  <col style="width: 3%;" />
                  <col style="width: 18%;" />
                  <col style="width: 27%;" />
                  <col style="width: 14%;" />
                  <col style="width: 7%;" />
                  <col style="width: 12%;" />
                  <col style="width: 19%;" />
                </colgroup>
                <thead>
                  <tr class="style1" style="height: 17px; background-color: #99CCFF;">
                    <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">No.</th>
                    <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Code</th>
                    <th class="px-2 py-1 border border-slate-300 text-left" style="font-weight: bold; font-size: 11px;">Course</th>
                    <th class="px-2 py-1 border border-slate-300 text-center" style="font-weight: bold; font-size: 11px;">Suggested Intake</th>
                    <th class="px-2 py-1 border border-slate-300 text-center" style="font-weight: bold; font-size: 11px;">Credit</th>
                    <th class="px-2 py-1 border border-slate-300 text-center" style="font-weight: bold; font-size: 11px;">Grade</th>
                    <th class="px-2 py-1 border border-slate-300 text-center" style="font-weight: bold; font-size: 11px;">Status</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="m in dbaModules" :key="`${s.matrix_no}-${m.code}`">
                    <tr v-if="!isSubjectDeleted(s.matrix_no, m.code)" class="style1" style="height: 17px;">
                      <td class="group px-2 py-1 border border-slate-300 text-center text-[11px] relative">
                        <span class="group-hover:opacity-0">{{ rowNumber(s.matrix_no, m.code) }}</span>
                        <button @click.stop="toggleDeleteSubject(s.matrix_no, m.code)" class="absolute inset-0 bg-red-600 text-white opacity-0 group-hover:opacity-100 text-[9px] font-bold flex items-center justify-center" title="Delete subject">✕</button>
                      </td>
                      <td class="px-2 py-1 border border-slate-300 text-left font-medium text-[11px]">{{ m.code }}</td>
                      <td class="px-2 py-1 border border-slate-300 text-left text-[11px]">{{ m.name }}</td>
                      <td class="px-2 py-1 border border-slate-300 text-center text-[11px]">
                        <template v-if="suggestedMap[s.matrix_no]?.[m.code]">
                          <select
                            :value="intakeOverrides[s.matrix_no]?.[m.code] || ''"
                            @change="onIntakeOverride(s.matrix_no, m.code, $event)"
                            class="w-full bg-white border px-1.5 py-0.5 text-[11px] leading-tight"
                            :class="intakeOverloaded(s.matrix_no, m.code) ? 'border-red-500 text-red-700 font-bold' : 'border-slate-300'"
                            :title="intakePrereqWarning(s, m.code) || 'Select a different intake for this subject (overrides the suggestion)'"
                          >
                            <option value="" :selected="!intakeOverrides[s.matrix_no]?.[m.code]">{{ autoSuggestedMap[s.matrix_no]?.[m.code] || '—' }}</option>
                            <option v-for="opt in intakeOptionsFor(s.matrix_no, m.code)" :key="opt" :value="opt" :selected="intakeOverrides[s.matrix_no]?.[m.code] === opt">{{ opt }}</option>
                          </select>
                          <div v-if="intakeOverloaded(s.matrix_no, m.code)" class="text-[9px] font-bold text-red-600">⚠ {{ intakeTotalsMap[s.matrix_no]?.[suggestedMap[s.matrix_no][m.code]] }}/{{ TERM_CREDIT_CAP }} cr</div>
                          <div v-if="intakePrereqWarning(s, m.code)" class="text-[9px] font-bold text-red-600" :title="intakePrereqWarning(s, m.code)">⚠ prerequisite</div>
                        </template>
                        <span v-else>—</span>
                      </td>
                      <td class="px-2 py-1 border border-slate-300 text-center text-[11px]">{{ m.credits }}</td>
                      <td class="px-2 py-1 border border-slate-300 text-center">
                        <span v-if="studentGrade(s, m.code)" class="font-medium text-[11px]">{{ studentGrade(s, m.code) }}</span>
                        <span v-else class="text-slate-300 text-[11px]">—</span>
                      </td>
                      <td class="px-2 py-1 border border-slate-300 text-center">
                        <span v-if="studentGrade(s, m.code)" :class="isPass(studentGrade(s, m.code)) ? 'bg-emerald-100 text-emerald-700 border border-emerald-300' : 'bg-red-100 text-red-700 border border-red-300'" class="inline-block px-2 py-0.5 rounded text-[10px] font-medium">
                          {{ isPass(studentGrade(s, m.code)) ? 'PASS' : 'FAIL' }}
                        </span>
                        <span v-else class="bg-amber-100 text-amber-700 border border-amber-300 inline-block px-2 py-0.5 rounded text-[10px] font-medium">REMAINING</span>
                      </td>
                    </tr>
                    <tr v-else class="style1" style="height: 17px; opacity: 0.6;">
                      <td class="group px-2 py-1 border border-slate-300 text-center text-[11px] relative">
                        <button @click.stop="toggleDeleteSubject(s.matrix_no, m.code)" class="absolute inset-0 bg-blue-600 text-white flex items-center justify-center" title="Undo delete">
                          <svg class="w-3 h-4" fill="currentColor" viewBox="0 0 454.839 454.839" xmlns="http://www.w3.org/2000/svg">
                            <path d="M404.908,283.853c0,94.282-76.71,170.986-170.986,170.986h-60.526c-10.03,0-18.158-8.127-18.158-18.157v-6.053c0-10.031,8.127-18.158,18.158-18.158h60.526c70.917,0,128.618-57.701,128.618-128.618c0-70.917-57.701-128.618-128.618-128.618H122.255l76.905,76.905c8.26,8.257,8.26,21.699,0,29.956c-8.015,8.009-21.964,7.997-29.961,0L56.137,149.031c-4.001-4.001-6.206-9.321-6.206-14.981c0-5.656,2.205-10.979,6.206-14.978L169.205,6.002c7.997-8.003,21.958-8.003,29.956,0c8.26,8.255,8.26,21.699,0,29.953l-76.905,76.911h111.666C328.198,112.866,404.908,189.573,404.908,283.853z"/>
                          </svg>
                        </button>
                      </td>
                      <td class="px-2 py-1 border border-slate-300 text-left text-slate-400 text-[11px] line-through">{{ m.code }}</td>
                      <td class="px-2 py-1 border border-slate-300 text-left text-slate-400 text-[11px] line-through">{{ m.name }}</td>
                      <td class="px-2 py-1 border border-slate-300 text-center text-slate-400 text-[11px]">—</td>
                      <td class="px-2 py-1 border border-slate-300 text-center text-slate-400 text-[11px]">{{ m.credits }}</td>
                      <td class="px-2 py-1 border border-slate-300 text-center text-slate-400 text-[11px]">—</td>
                      <td class="px-2 py-1 border border-slate-300 text-center text-slate-400 text-[11px]">—</td>
                    </tr>
                  </template>
                </tbody>
                <tfoot>
                  <tr class="style1" style="background-color: #F0F8FF; height: 17px;">
                    <td class="px-2 py-1 border border-slate-300 text-left font-bold text-[11px]" colspan="4">TOTAL</td>
                    <td class="px-2 py-1 border border-slate-300 text-center font-bold text-[11px]">{{ dbaRemaining[s.matrix_no]?.totalCredits ?? 0 }}</td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                  </tr>
                  <tr class="style1" style="background-color: #F0F8FF; height: 17px;">
                    <td class="px-2 py-1 border border-slate-300 text-left font-bold text-[11px]" colspan="4">Credits Passed</td>
                    <td class="px-2 py-1 border border-slate-300 text-center font-bold text-emerald-700 text-[11px]">{{ dbaPassedCredits(s) }}</td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                  </tr>
                  <tr class="style1" style="background-color: #F0F8FF; height: 17px;">
                    <td class="px-2 py-1 border border-slate-300 text-left font-bold text-[11px]" colspan="4">Credits Remaining</td>
                    <td class="px-2 py-1 border border-slate-300 text-center font-bold text-red-700 text-[11px]">{{ dbaRemainingCredits(s) }}</td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                  </tr>
                  <tr class="style1" style="background-color: #F0F8FF; height: 17px;">
                    <td class="px-2 py-1 border border-slate-300 text-left font-bold text-[11px]" colspan="4">Courses Passed</td>
                    <td class="px-2 py-1 border border-slate-300 text-center font-bold text-emerald-700 text-[11px]">{{ dbaCourseCounts(s).passed }}</td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                  </tr>
                  <tr class="style1" style="background-color: #F0F8FF; height: 17px;">
                    <td class="px-2 py-1 border border-slate-300 text-left font-bold text-[11px]" colspan="4">Courses Remaining</td>
                    <td class="px-2 py-1 border border-slate-300 text-center font-bold text-red-700 text-[11px]">{{ dbaCourseCounts(s).remaining }}</td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                    <td class="px-2 py-1 border border-slate-300"></td>
                  </tr>
                  <tr class="style1" style="background-color: #99CCFF; height: 17px;">
                    <td class="px-2 py-1 border border-slate-300 text-left font-bold text-[11px]" colspan="5">TOTAL CREDIT PASS : {{ dbaPassedCredits(s) }}</td>
                    <td class="px-2 py-1 border border-slate-300 border-r-0 text-right font-bold text-[11px]">GRADUATION STATUS</td>
                    <td class="px-2 py-1 border border-slate-300 border-l-0 text-center">
                      <span v-if="dbaRemainingCredits(s) === 0" class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-300">COMPLETE</span>
                      <span v-else class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-700 border border-red-300">INCOMPLETE</span>
                    </td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
          </div>
        </div>

      <!-- Subject Demand Matrix (Projected Class Sizes by Intake) -->
      <div v-if="subjectDemandMatrix" class="mt-6 pt-4 border-t border-slate-200 bg-white">
        <div class="bg-slate-200 px-3 py-2 border-b border-slate-300">
          <h3 class="font-semibold text-slate-900 text-sm">Subject Demand Matrix — Projected Class Sizes by Intake</h3>
          <p class="text-[10px] text-slate-500 mt-0.5">Based on suggested intakes (with manual overrides). Prerequisites and credit hours from programme structure.</p>
        </div>
        <div class="overflow-x-auto mt-2">
          <table class="w-full border-collapse border border-slate-300 text-[11px]" style="table-layout: fixed;">
            <colgroup>
              <col style="width: 120px;" />
              <col v-for="col in subjectDemandMatrix.columns" :key="col.code" style="width: 100px;" />
            </colgroup>
            <thead>
              <tr class="bg-slate-100">
                <td class="border border-slate-300 px-2 py-1 text-left font-bold text-[10px]">Prerequisites</td>
                <td v-for="col in subjectDemandMatrix.columns" :key="col.code" class="border border-slate-300 px-2 py-1 text-center text-[10px] text-slate-600 whitespace-normal break-words">
                  {{ subjectDemandMatrix.prereqMap[normalizeCodeKey(col.code)]?.map(pk => subjectDemandMatrix.codeByKey.get(pk) || pk).join(', ') || '—' }}
                </td>
              </tr>
              <tr class="bg-slate-100">
                <td class="border border-slate-300 px-2 py-1 text-left font-bold text-[10px]">Credit hours</td>
                <td v-for="col in subjectDemandMatrix.columns" :key="col.code" class="border border-slate-300 px-2 py-1 text-center font-bold text-[10px]">{{ col.credits }}</td>
              </tr>
              <tr class="bg-[#99CCFF]">
                <th class="border border-slate-300 px-2 py-1 text-left font-bold text-[11px]">Intake</th>
                <th v-for="col in subjectDemandMatrix.columns" :key="col.code" class="border border-slate-300 px-2 py-1 text-center font-bold text-[10px] whitespace-normal break-words">{{ col.code }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="intake in subjectDemandMatrix.intakes" :key="intake" class="bg-white">
                <td class="border border-slate-300 px-2 py-1 text-left font-medium text-[11px] text-slate-900">{{ intake }}</td>
                <td v-for="col in subjectDemandMatrix.columns" :key="col.code" class="border border-slate-300 px-2 py-1 text-center font-bold text-[11px]">
                  {{ subjectDemandMatrix.matrix[intake][col.code] }}
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="bg-slate-200">
                <td class="border border-slate-300 px-2 py-1 text-left font-bold text-[11px]">Total students</td>
                <td v-for="col in subjectDemandMatrix.columns" :key="col.code" class="border border-slate-300 px-2 py-1 text-center font-bold text-[11px] text-blue-700">
                  {{ subjectDemandMatrix.intakes.reduce((sum, inc) => sum + (subjectDemandMatrix.matrix[inc][col.code] || 0), 0) }}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <!-- Study Plan -->
      <div v-if="gradePreview && dbaModules.length" id="section-study-plan" class="mt-4 -mx-4 lg:-mx-6 scroll-mt-4">
        <div class="bg-slate-900 px-4 py-4 flex items-center gap-2">
          <h2 class="font-semibold text-white">Study Plan</h2>
          <span class="ml-auto text-xs text-slate-300">{{ progressStudents.length }} student(s) · {{ studyModules.length }} subject(s) in plan</span>
        </div>
        <div class="p-4 space-y-4 bg-white">
          <div v-if="!progressStudents.length" class="text-sm text-slate-500">No students match this filter.</div>
          <div v-for="s in progressStudents" :key="s.matrix_no" class="bg-white border border-#99CCFF rounded overflow-hidden text-[12px] font-sans">
            <div class="bg-slate-200 border-b border-slate-300 px-3 py-1.5 flex items-center justify-between gap-4 cursor-pointer hover:bg-slate-300" @click="studyCollapsed[s.matrix_no] = !studyCollapsed[s.matrix_no]">
              <div class="min-w-0 flex-1">
                <div class="font-semibold text-slate-900 text-sm truncate">{{ s.matrix_no }} — {{ s.full_name || '-' }}</div>
                <div class="text-[11px] text-slate-700">{{ selectedProgramme || 'Programme' }} Study Plan</div>
              </div>
              <div class="text-right whitespace-nowrap flex-shrink-0">
                <div class="text-[11px] font-medium text-slate-900">Remaining: {{ programmeProgress(s, studyModules).remainingCredits }} cr</div>
                <div class="text-[11px] text-slate-700">Courses Remaining: {{ programmeProgress(s, studyModules).remaining.length }}</div>
              </div>
              <button class="px-2.5 py-1 bg-blue-900 text-white rounded text-[11px] hover:bg-blue-800 flex-shrink-0 disabled:opacity-40" @click.stop="downloadStudyPlanPdf(s)" :disabled="studyPdfBusy === s.matrix_no">{{ studyPdfBusy === s.matrix_no ? 'Generating...' : 'Download PDF' }}</button>
              <svg class="w-4 h-4 text-slate-600 flex-shrink-0 transition-transform" :class="{ 'rotate-180': studyCollapsed[s.matrix_no] }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </div>
            <div v-show="studyCollapsed[s.matrix_no]" class="p-3">
              <template v-for="plan in [buildStudyPlan(s)]" :key="'plan'">
                <div style="width: 676px; max-width: 100%; margin: 0 auto; font-family: sans-serif; color: #000;">
                  <div class="text-center font-bold" style="font-size: 15px;">Study Plan</div>
                  <div class="flex justify-between items-start" style="font-size: 11px; margin-top: 8px;">
                    <div>
                      <div>NAME : {{ (s.full_name || '-').toUpperCase() }}</div>
                      <div>PROGRAMME : {{ selectedProgramme || '-' }}</div>
                    </div>
                    <div>ID : {{ s.matrix_no }}</div>
                  </div>
                  <div class="overflow-x-auto" style="margin-top: 8px;">
                    <table style="width: 676px; border-collapse: collapse; table-layout: fixed; font-size: 10px; color: #000; background: #fff;">
                      <colgroup>
                        <col style="width: 166px;" />
                        <col style="width: 282px;" />
                        <col style="width: 99px;" />
                        <col style="width: 127px;" />
                      </colgroup>
                      <thead>
                        <tr style="height: 34px; background-color: #D7D7D7;">
                          <th style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">Course Code</th>
                          <th style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">Course Name</th>
                          <th style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">Credit Hour</th>
                          <th style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">Pre-requisite (if any)</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr style="height: 17px; background-color: #C0C0C0;">
                          <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; border-left: 1px solid #000; padding: 1px 4px;"></td>
                          <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">Course Completed</td>
                          <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 1px 4px;"></td>
                          <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; border-right: 1px solid #000; padding: 1px 4px;"></td>
                        </tr>
                        <tr v-for="m in plan.completed" :key="'c-' + m.code" style="height: 17px; background-color: #fff;">
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.code }}</td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.name }}</td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.credits }}</td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.prereq || '' }}</td>
                        </tr>
                        <tr :style="{ height: '17px', backgroundColor: plan.terms.length ? '#fff' : '#C0C0C0' }">
                          <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">Total</td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">{{ plan.completedTotal }}</td>
                          <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                        </tr>
                        <template v-for="(t, tIdx) in plan.terms" :key="t.label">
                          <tr style="height: 17px; background-color: #C0C0C0;">
                            <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; border-left: 1px solid #000; padding: 1px 4px;"></td>
                            <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">{{ termHeading(t.label) }}</td>
                            <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 1px 4px;"></td>
                            <td style="border-top: 1px solid #000; border-bottom: 1px solid #000; border-right: 1px solid #000; padding: 1px 4px;"></td>
                          </tr>
                          <tr v-for="m in t.subjects" :key="t.label + '-' + m.code" style="height: 17px; background-color: #fff;">
                            <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.code }}</td>
                            <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.name }}</td>
                            <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.credits }}</td>
                            <td style="border: 1px solid #000; text-align: center; vertical-align: middle; padding: 1px 4px;">{{ m.prereq || '' }}</td>
                          </tr>
                          <tr :style="{ height: '17px', backgroundColor: tIdx === plan.terms.length - 1 ? '#C0C0C0' : '#fff' }">
                            <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                            <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">Total</td>
                            <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">{{ t.total }}</td>
                            <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                          </tr>
                        </template>
                        <tr style="height: 18px; background-color: #C0C0C0;">
                          <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">OVERALL TOTAL CREDITS</td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">{{ plan.overallTotal }}</td>
                          <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                        </tr>
                        <tr style="height: 18px; background-color: #C0C0C0;">
                          <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">OVERALL REMAINING CREDITS</td>
                          <td style="border: 1px solid #000; text-align: center; vertical-align: middle; font-weight: bold; padding: 1px 4px;">{{ plan.remainingTotal }}</td>
                          <td style="border: 1px solid #000; padding: 1px 4px;"></td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                  <div style="font-size: 12px; margin-top: 12px; text-align: left;">This study plan is designed for you to follow through for on-time graduation. Your request to change this plan or failure to adhere to this plan may cause delay in your graduation.</div>
                </div>
              </template>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Save History Dialog -->
  <div v-if="showSaveHistoryDialog" class="fixed inset-0 z-50 flex items-center justify-center">
    <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="showSaveHistoryDialog = false"></div>
    <div class="bg-white rounded-lg p-6 max-w-md w-full mx-4 shadow-xl relative z-10">
      <h3 class="text-lg font-semibold text-slate-900 mb-4">Save Comparison to History</h3>
      <div class="mb-4">
        <label class="block text-xs font-medium text-slate-700 mb-1">Name</label>
        <input v-model="newHistoryName" type="text" class="w-full px-3 py-2 border border-slate-200 rounded text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none" placeholder="e.g. Semester 1 2025 Plan vs Actual" />
      </div>
      <div class="flex items-center gap-2">
        <button @click="showSaveHistoryDialog = false; newHistoryName = ''" class="px-4 py-2 text-slate-600 bg-slate-100 rounded hover:bg-slate-200 text-sm">Cancel</button>
        <button @click="saveToLoadHistory" :disabled="savingHistory" class="px-4 py-2 bg-blue-900 text-white rounded hover:bg-blue-800 disabled:opacity-40 text-sm">{{ savingHistory ? 'Saving...' : 'Save' }}</button>
      </div>
    </div>
  </div>
</template>
