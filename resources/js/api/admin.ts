import { deleteJson, getJson, postJson, putJson } from '@/lib/http'
import type {
  AdminCounts,
  AdminOverview,
  AdminSearchResults,
  AdminSession,
  RegistrationMode,
  StaffMember,
  StaffRole,
  StaffRoleInput,
  StaffRoles,
} from '@/types/admin'

const BASE = '/api/v1.2/admin'

export function fetchAdminSession(): Promise<AdminSession> {
  return getJson<AdminSession>(`${BASE}/session`)
}

export function fetchAdminCounts(): Promise<AdminCounts> {
  return getJson<AdminCounts>(`${BASE}/counts`)
}

export function fetchAdminOverview(): Promise<AdminOverview> {
  return getJson<AdminOverview>(`${BASE}/overview`)
}

export function updateRegistrationMode(status: RegistrationMode): Promise<{ registration: RegistrationMode }> {
  return putJson<{ registration: RegistrationMode }>(`${BASE}/overview/registration`, { status })
}

export function searchAdmin(q: string): Promise<AdminSearchResults> {
  return getJson<AdminSearchResults>(`${BASE}/search`, { params: { q } })
}

export function fetchStaffRoles(): Promise<StaffRoles> {
  return getJson<StaffRoles>(`${BASE}/roles`)
}

export function createStaffRole(input: StaffRoleInput): Promise<StaffRole> {
  return postJson<StaffRole>(`${BASE}/roles`, input)
}

export function updateStaffRole(id: string, input: StaffRoleInput): Promise<StaffRole> {
  return putJson<StaffRole>(`${BASE}/roles/${id}`, input)
}

export function deleteStaffRole(id: string): Promise<{ deleted: boolean }> {
  return deleteJson<{ deleted: boolean }>(`${BASE}/roles/${id}`)
}

export function fetchStaffRoleMembers(id: string): Promise<StaffMember[]> {
  return getJson<StaffMember[]>(`${BASE}/roles/${id}/members`)
}

export function addStaffRoleMember(id: string, username: string): Promise<StaffMember> {
  return postJson<StaffMember>(`${BASE}/roles/${id}/members`, { username })
}

export function removeStaffRoleMember(id: string, userId: string): Promise<{ removed: boolean }> {
  return deleteJson<{ removed: boolean }>(`${BASE}/roles/${id}/members/${userId}`)
}
