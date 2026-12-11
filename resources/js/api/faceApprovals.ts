// resources/js/api/faceApprovals.ts
import axios from "./axios";

export type ApprovalStatus = "pending" | "awaiting_id" | "approved" | "rejected";
export type PhotoType = "id" | "front" | "left" | "right";

interface Person {
    user_id: number;
    first_name: string;
    last_name: string;
    id_no: string | null;
    email?: string;
}

export interface FaceApproval {
    id: number;
    status: ApprovalStatus;
    registered_at: string | null;
    user: Person;
    id_check: { similarity: number; reason: string | null } | null;
    duplicate: { score: number; user: Person | null } | null;
    rejection_reason: string | null;
}

export const faceApprovalAPI = {
    list: (params: { status: ApprovalStatus; search?: string; page?: number }) =>
        axios.get("/face-approvals", { params }),
    photo: (id: number, type: PhotoType) =>
        axios.get(`/face-approvals/${id}/photo/${type}`, { responseType: "blob" }),
    approve: (id: number) => axios.post(`/face-approvals/${id}/approve`),
    reject: (id: number, reason: string) =>
        axios.post(`/face-approvals/${id}/reject`, { reason }),
};
