import api from '../api/axios';
import { invalidatePrivateImages } from '../api/privateImageCache.js';
import { getBranchOperationsReceivedAt } from '../utils/branchOperationsApplicationReadState';

/**
 * Creates a new loan lead.
 * @param {Object} leadData - { name, phone, address }
 * @returns {Promise<Object>}
 */
export const createLead = async (leadData) => {
  const response = await api.post('/leads', leadData);
  return response.data;
};

/**
 * Fetches dashboard statistics and charts data for loan leads.
 * @returns {Promise<Object>}
 */
export const getDashboardData = async ({ signal } = {}) => {
  const response = await api.get('/leads/dashboard', { signal });
  return response.data;
};

/**
 * Fetches all loan leads.
 * @returns {Promise<Object>}
 */
export const getLeads = async ({ queryKey, signal }) => {
  const search = queryKey[3] || '';
  if (queryKey[4] === 'page') {
    const response = await api.get('/leads/list', { params: { search, status: queryKey[5], limit: 25, offset: (queryKey[6] - 1) * 25 }, signal });
    return response.data;
  }
  const url = search ? `/leads/list?search=${encodeURIComponent(search)}` : '/leads/list';
  const response = await api.get(url, { signal });
  return response.data;
};

/**
 * Updates the status of a loan lead.
 * @param {number} id - Lead ID
 * @param {string} status - New status ('Follow Up', 'Not Interested', 'Converted')
 * @returns {Promise<Object>}
 */
export const updateLeadStatus = async (id, status, loan_type = null) => {
  const payload = { status };
  if (loan_type) payload.loan_type = loan_type;
  const response = await api.put(`/leads/${id}/status`, payload);
  return response.data;
};

/**
 * Submits or saves draft for a loan application to backend DB in JSON format.
 * @param {string} loanType - Type of loan ('Business Loan', 'Personal Loan', etc.)
 * @param {Object} formData - Complete form data object
 * @param {string} status - 'Created' or 'Draft'
 * @returns {Promise<Object>}
 */
export const submitLoanApplication = async (loanType, formData, status = 'Created') => {
  const payload = {
    loan_type: loanType,
    applicant_name: formData.applicant_name || formData.name || '',
    phone_number: formData.phone_number || formData.phone || '',
    status: status,
    form_data: formData
  };
  const response = await api.post('/loans/applications', payload);
  return response.data;
};

/**
 * Fetches created and draft loan applications.
 * @returns {Promise<Object>}
 */
export const getLoanApplications = async ({ signal } = {}) => {
  const response = await api.get('/loans/applications', { signal });
  return response.data;
};

/**
 * Deletes a loan application.
 * @param {string|number} appId - Application ID
 * @returns {Promise<Object>}
 */
export const deleteLoanApplication = async (appId) => {
  const response = await api.delete(`/loans/applications/${encodeURIComponent(appId)}`);
  invalidatePrivateImages('/media/loan-applications/'+encodeURIComponent(appId)+'/');
  return response.data;
};

/**
 * Saves/updates documents for a loan application.
 * @param {string} appId - Application ID or UUID
 * @param {Object} documents - Map or array of document objects
 */
export const saveLoanDocuments = async (appId, slotKey, file) => {
  const form = new FormData();
  form.append('slot_key', slotKey);
  form.append('file', file);
  const response = await api.post(`/loans/applications/${encodeURIComponent(appId)}/documents`, form, {headers:{'Content-Type':'multipart/form-data'}});
  invalidatePrivateImages('/media/loan-applications/'+encodeURIComponent(appId)+'/documents/');
  return response.data;
};

/**
 * Deletes a document from a loan application.
 * @param {string} appId - Application ID or UUID
 * @param {string} docKey - Document key
 */
export const deleteLoanDocument = async (appId, docKey) => {
  const response = await api.delete(`/loans/applications/${encodeURIComponent(appId)}/documents/${encodeURIComponent(docKey)}`);
  invalidatePrivateImages('/media/loan-applications/'+encodeURIComponent(appId)+'/documents/');
  return response.data;
};

/**
 * Updates the status of a loan application and adds a timeline event.
 * @param {string} appId - Application ID or UUID
 * @param {string} status - New status
 * @param {Object} timelineEvent - Event object to append to timeline array
 * @param {Object} signatureData - Object containing the signature mapping (e.g., { "Origination": url })
 */
export const transferLoanApplication = async (appId, signatureDataUrl) => {
  if(typeof signatureDataUrl !== 'string' || !signatureDataUrl.startsWith('data:image/png;base64,')) throw new Error('A signature is required.');
  const blob=await (await fetch(signatureDataUrl)).blob();
  if(blob.type!=='image/png'||blob.size<1||blob.size>2*1024*1024) throw new Error('Signature must be a PNG image of at most 2 MB.');
  const form=new FormData();
  form.append('signature_file',blob,'signature.png');
  const response=await api.post(`/loans/applications/${encodeURIComponent(appId)}/transfer`,form,{headers:{'Content-Type':'multipart/form-data'}});
  invalidatePrivateImages('/media/loan-applications/'+encodeURIComponent(appId)+'/');
  return response.data;
};

/**
 * Updates an existing loan application in Branch Operations with audit logging.
 * @param {string|number} appId - Application ID or UUID
 * @param {Object} formData - Updated form data object
 * @param {string} loanType - Loan type ('Personal Loan' or 'Business Loan')
 * @returns {Promise<Object>}
 */
export const updateLoanApplicationDetails = async (appId, formData, loanType) => {
  const payload = {
    loan_type: loanType,
    applicant_name: formData.applicant_name || formData.name || '',
    phone_number: formData.phone_number || formData.phone || '',
    form_data: formData
  };
  const response = await api.put(`/branch-operations/applications/${encodeURIComponent(appId)}`, payload);
  return response.data;
};

/**
 * Fetches dashboard statistics and charts data for branch operations.
 * @param {Object} context - React Query query context
 * @returns {Promise<Object>}
 */
export const getBranchDashboardData = async ({ queryKey, signal } = {}) => {
  const employeeId = queryKey?.[1] || '';
  const pipeline = queryKey?.[2] || 'all';
  const params = new URLSearchParams();
  if (employeeId && employeeId !== 'all') params.append('employee_id', employeeId);
  if (pipeline && pipeline !== 'all') params.append('pipeline', pipeline);

  const qs = params.toString();
  const url = qs ? `/branch-operations/dashboard?${qs}` : '/branch-operations/dashboard';
  const response = await api.get(url, { signal });
  return response.data;
};

/**
 * Fetches loan applications belonging to the user's branch that have reached Branch Operations stage.
 * @returns {Promise<Object>}
 */
export const getBranchLoanApplications = async ({ signal } = {}) => {
  const response = await api.get('/branch-operations/applications', { signal });
  return response.data;
};

export const markBranchOperationsApplicationAsSeen = async (application) => {
  const receivedAt = getBranchOperationsReceivedAt(application);
  if (!application?.id || !receivedAt) {
    throw new Error('Cannot mark this application as seen without its Branch Operations transfer timestamp.');
  }

  const response = await api.post(
    `/branch-operations/applications/${encodeURIComponent(application.id)}/seen`,
    { received_at: receivedAt }
  );
  return response.data;
};

/**
 * Updates an existing loan application in Branch Operations with audit logging.
 * @param {string|number} appId - Application ID or UUID
 * @param {Object} formData - Updated form data object
 * @param {string} loanType - Loan type ('Personal Loan' or 'Business Loan')
 * @returns {Promise<Object>}
 */
export const updateBranchLoanApplication = async (appId, formData, loanType) => {
  const payload = {
    loan_type: loanType,
    applicant_name: formData.applicant_name || formData.name || '',
    phone_number: formData.phone_number || formData.phone || '',
    form_data: formData
  };
  const response = await api.put(`/branch-operations/applications/${encodeURIComponent(appId)}`, payload);
  return response.data;
};

/**
 * Fetches company branches through the authenticated HRMS API.
 * @returns {Promise<Array>} List of { id, name }
 */
export const getBranches = async ({ signal } = {}) => {
  const { data } = await api.get('/branches', { signal });
  return [...(data.branches || [])].sort((a,b) => String(a.name).localeCompare(String(b.name)));
};

/**
 * Fetches all leads (both loan and sales) belonging to the user's branch for Branch Operations.
 * @param {Object} context - React Query query context
 * @returns {Promise<Object>}
 */
export const getBranchLeads = async ({ queryKey, signal } = {}) => {
  const employeeId = queryKey?.[1] || '';
  const pipeline = queryKey?.[2] || 'all';
  const status = queryKey?.[3] || 'All';
  const search = queryKey?.[4] || '';

  const params = new URLSearchParams();
  if (employeeId && employeeId !== 'all') params.append('employee_id', employeeId);
  if (pipeline && pipeline !== 'all') params.append('pipeline', pipeline);
  if (status && status !== 'All') params.append('status', status);
  if (search && search.trim()) params.append('search', search.trim());
  if (queryKey?.[5]) { params.append('limit','25'); params.append('offset',String((queryKey[5]-1)*25)); }

  const qs = params.toString();
  const url = qs ? `/branch-operations/leads?${qs}` : '/branch-operations/leads';
  const response = await api.get(url,{signal});
  return response.data;
};

export const getLoanMembersPage = async ({queryKey,signal}) => {
  const response = await api.get('/members',{params:{search:queryKey[3],limit:25,offset:(queryKey[4]-1)*25},signal});
  return response.data;
};

// Page directory requests are separate from the legacy detail/selection list contract.
export const getLoanApplicationsPage = async ({queryKey,signal}) => {
  const [portal,,,page,limit,search,status,loan_type,sort]=queryKey;
  const url=portal==='branchOperations'?'/branch-operations/applications':'/loans/applications';
  const response=await api.get(url,{params:{limit,offset:(page-1)*limit,search,status,loan_type,sort},signal});
  return response.data;
};
