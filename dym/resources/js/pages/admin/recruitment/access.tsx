import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AdminPage from '@/components/admin/admin-page';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { update } from '@/routes/admin/recruitment/access';
import type { Option } from '@/types/admin';

type UserAccess = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    permissions: string[];
};

type Props = {
    users: UserAccess[];
    roles: Option[];
    roleDefaults: Record<string, string[]>;
    permissions: Record<string, string>;
};

function UserPermissions({
    user,
    roles,
    roleDefaults,
    permissions,
}: {
    user: UserAccess;
    roles: Option[];
    roleDefaults: Record<string, string[]>;
    permissions: Record<string, string>;
}) {
    const [role, setRole] = useState(user.role ?? '');
    const [selected, setSelected] = useState(user.permissions);
    const [saving, setSaving] = useState(false);

    const save = () => {
        router.put(
            update.url(user.id),
            { role, permissions: selected },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div>
                <h2 className="font-semibold">{user.name}</h2>
                <p className="text-sm text-muted-foreground">{user.email}</p>
            </div>

            <Select
                value={role}
                onValueChange={(value) => {
                    setRole(value);
                    setSelected(roleDefaults[value] ?? []);
                }}
            >
                <SelectTrigger aria-label={`Rôle de ${user.name}`}>
                    <SelectValue placeholder="Choisir un rôle modèle" />
                </SelectTrigger>
                <SelectContent>
                    {roles.map((item) => (
                        <SelectItem key={item.value} value={item.value}>
                            {item.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <div className="grid gap-3 sm:grid-cols-2">
                {Object.entries(permissions).map(([key, label]) => (
                    <label key={key} className="flex items-start gap-2 text-sm">
                        <Checkbox
                            checked={selected.includes(key)}
                            onCheckedChange={(checked) =>
                                setSelected((current) =>
                                    checked
                                        ? [...new Set([...current, key])]
                                        : current.filter(
                                              (value) => value !== key,
                                          ),
                                )
                            }
                            aria-label={label}
                        />
                        <span>{label}</span>
                    </label>
                ))}
            </div>

            <InputError
                message={
                    usePage<{ errors: Record<string, string> }>().props.errors
                        .permissions
                }
            />
            <Button disabled={!role || saving} onClick={save}>
                {saving ? 'Enregistrement…' : 'Enregistrer les permissions'}
            </Button>
        </section>
    );
}

export default function RecruitmentAccess({
    users,
    roles,
    roleDefaults,
    permissions,
}: Props) {
    return (
        <AdminPage
            title="Accès au recrutement"
            description="Les rôles proposent des droits de départ. Ajustez ensuite les permissions de chaque personne."
        >
            {users.length === 0 ? (
                <p className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                    Aucun compte non administrateur à configurer.
                </p>
            ) : (
                <div className="space-y-4">
                    {users.map((user) => (
                        <UserPermissions
                            key={user.id}
                            user={user}
                            roles={roles}
                            roleDefaults={roleDefaults}
                            permissions={permissions}
                        />
                    ))}
                </div>
            )}
        </AdminPage>
    );
}
