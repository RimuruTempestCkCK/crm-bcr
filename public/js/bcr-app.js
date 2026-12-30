/* Bumi Citra Regency - Application Bootstrap (ES Modules) */
import {
  cfg,
  toast,
  rescueToast,
  menu,
  toggleSidebar,
  toggleTheme,
  closeModal,
  toggleFieldPw,
  setPageRefresher,
} from './modules/core.js';
import {
  loadDashboard,
  setDashPage,
  onDashPeriodChange,
  onDashManualDate,
  applyDashDateFilter,
  resetDashDateFilter,
  renderLineChart,
  getLastTrendPoints,
} from './modules/dashboard.js';
import {
  loadSubmissions,
  onSubSearch,
  setSubFilter,
  setSubPage,
  resetSubFilter,
  renderSubmissions,
  openNewSubmission,
  onSubUnitChange,
  syncUnitPrice,
  syncDueDateHint,
  syncRevDueDateHint,
  submitNewSubmission,
  openSubmissionDetail,
  openEditSubmissionBookingFee,
  submitEditSubmissionBookingFee,
  printSubmission,
  printSubmissionsList,
  toggleRevisiForm,
  toggleResubmitForm,
  syncRevisiPrice,
  syncResubmitPrice,
  submitDecision,
  submitResubmit,
} from './modules/submissions.js';
import {
  loadUnits,
  onUnitSearch,
  setUnitFilter,
  filterByBlock,
  openBookingFeeModal,
  submitBookingFees,
  zoomMap,
  resetMapView,
  setUnitPage,
  resetUnitFilter,
  openUnitDetail,
  renderUnits,
  openUnitForm,
  submitUnitForm,
  deleteUnit,
} from './modules/units.js';
import {
  loadUsers,
  onUserSearch,
  setUserFilter,
  setUserPage,
  resetUserFilter,
  renderUsers,
  toggleRevealUserPw,
  openUserForm,
  submitUserForm,
  deleteUser,
} from './modules/users.js';
import { submitChangePassword } from './modules/profile.js';
import {
  loadRekap,
  setRekapMode,
  onRekapSearch,
  setRekapStatus,
  resetRekapFilter,
  printRekap,
  setRekapPage,
  openRekapSchedule,
  setScheduleYear,
  onScheduleYearKeydown,
  toggleScheduleForm,
  fillScheduleEdit,
  submitRekapPayment,
} from './modules/rekap.js';
import {
  openCommissionModal,
  loadKomisiSop,
  openKomisiSopForm,
  submitKomisiSopRule,
  deleteKomisiSopRule,
  onCommissionTypeChange,
  submitCommissionRule,
  deleteCommissionRule,
  openCustomKomisiModal,
  toggleCustomKomisiForm,
  submitCustomKomisiItem,
  deleteCustomKomisiItem,
  submitCommissionRate,
  loadKomisi,
  onKomisiSearch,
  setKomisiStatus,
  resetKomisiFilter,
  setKomisiPage,
  loadFinKomisi,
  onFinKomisiSearch,
  setFinKomisiStatus,
  resetFinKomisiFilter,
  setFinKomisiPage,
  openDisburseModal,
  submitDisburse,
} from './modules/commissions.js';
import { loadLogs, onLogSearch, setLogPage } from './modules/logs.js';

function refreshCurrentPage() {
  const page = cfg.activePage;
  if (page === 'dashboard') loadDashboard();
  else if (page === 'pengajuan') loadSubmissions();
  else if (page === 'stok-unit') loadUnits();
  else if (page === 'komisi') {
    if (cfg.user.role === 'Finance' || cfg.user.isAdmin) loadFinKomisi();
    else loadKomisi();
  } else if (page === 'komisi-sop') loadKomisiSop();
  else if (page === 'rekap-penjualan') loadRekap();
  else if (page === 'logs') loadLogs();
  else if (page === 'users') loadUsers();
}

setPageRefresher(refreshCurrentPage);

window.BCR = {
  menu,
  toggleSidebar,
  toggleTheme,
  closeModal,
  toggleFieldPw,
  setDashPage,
  onDashPeriodChange,
  onDashManualDate,
  applyDashDateFilter,
  resetDashDateFilter,
  onSubSearch,
  setSubFilter,
  setSubPage,
  resetSubFilter,
  renderSubmissions,
  openNewSubmission,
  onSubUnitChange,
  syncUnitPrice,
  syncDueDateHint,
  syncRevDueDateHint,
  submitNewSubmission,
  openSubmissionDetail,
  openEditSubmissionBookingFee,
  submitEditSubmissionBookingFee,
  printSubmission,
  printSubmissionsList,
  toggleRevisiForm,
  toggleResubmitForm,
  syncRevisiPrice,
  syncResubmitPrice,
  submitDecision,
  submitResubmit,
  onUnitSearch,
  setUnitFilter,
  filterByBlock,
  openBookingFeeModal,
  submitBookingFees,
  zoomMap,
  resetMapView,
  setUnitPage,
  resetUnitFilter,
  openUnitDetail,
  renderUnits,
  openUnitForm,
  submitUnitForm,
  deleteUnit,
  onUserSearch,
  setUserFilter,
  setUserPage,
  resetUserFilter,
  renderUsers,
  toggleRevealUserPw,
  openUserForm,
  submitUserForm,
  deleteUser,
  loadRekap,
  setRekapMode,
  onRekapSearch,
  setRekapStatus,
  resetRekapFilter,
  printRekap,
  setRekapPage,
  openRekapSchedule,
  setScheduleYear,
  onScheduleYearKeydown,
  toggleScheduleForm,
  fillScheduleEdit,
  submitRekapPayment,
  loadLogs,
  onLogSearch,
  setLogPage,
  loadKomisi,
  openCommissionModal,
  loadKomisiSop,
  openKomisiSopForm,
  submitKomisiSopRule,
  deleteKomisiSopRule,
  onCommissionTypeChange,
  submitCommissionRule,
  deleteCommissionRule,
  openCustomKomisiModal,
  toggleCustomKomisiForm,
  submitCustomKomisiItem,
  deleteCustomKomisiItem,
  submitCommissionRate,
  onKomisiSearch,
  setKomisiStatus,
  resetKomisiFilter,
  setKomisiPage,
  loadFinKomisi,
  onFinKomisiSearch,
  setFinKomisiStatus,
  resetFinKomisiFilter,
  setFinKomisiPage,
  openDisburseModal,
  submitDisburse,
  submitChangePassword,
};

document.addEventListener('click', (e) => {
  const tr = e.target.closest('.table tbody tr');
  if (!tr) return;
  const tbody = tr.parentElement;
  if (!tbody) return;
  tbody.querySelectorAll('tr.is-row-selected').forEach((row) => {
    if (row !== tr) row.classList.remove('is-row-selected');
  });
  tr.classList.toggle('is-row-selected');
});

let chartResizeTimer = null;
function initApp() {
  document.getElementById('modal')?.addEventListener('close', rescueToast);
  window.addEventListener('resize', () => {
    const pts = getLastTrendPoints();
    if (!pts || !document.getElementById('chart-line-wrap')) return;
    clearTimeout(chartResizeTimer);
    chartResizeTimer = setTimeout(() => renderLineChart(pts), 120);
  });
  refreshCurrentPage();
  if (cfg.flashToast) {
    toast(cfg.flashToast);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initApp);
} else {
  initApp();
}
