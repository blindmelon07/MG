import { Link, usePage } from '@inertiajs/react';
import {
    BookMarked,
    BookOpen,
    BookUser,
    ChartColumn,
    Building2,
    CalendarRange,
    ClipboardList,
    DoorOpen,
    GraduationCap,
    LayoutGrid,
    LayoutList,
    Library,
    MapPin,
    Megaphone,
    MessageCircleQuestion,
    MonitorPlay,
    Palette,
    School,
    Tags,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { hasRole } from '@/lib/roles';
import { dashboard } from '@/routes';
import {
    index as advisoriesIndex,
    mine as myAdvisory,
} from '@/routes/admin/advisories';
import { index as announcementsIndex } from '@/routes/admin/announcements';
import { index as campusLocationsIndex } from '@/routes/admin/campus-locations';
import { index as chatbotFaqsIndex } from '@/routes/admin/chatbot-faqs';
import { index as coursesIndex } from '@/routes/admin/courses';
import { index as directoryIndex } from '@/routes/admin/directory-entries';
import { index as floorPlansIndex } from '@/routes/admin/floor-plans';
import { index as gradesIndex } from '@/routes/admin/grades';
import { edit as kioskThemeEdit } from '@/routes/admin/kiosk-theme';
import { index as manualCategoriesIndex } from '@/routes/admin/manual-categories';
import { index as manualsIndex } from '@/routes/admin/manuals';
import { index as reportsIndex } from '@/routes/admin/reports';
import { index as schoolYearsIndex } from '@/routes/admin/school-years';
import { index as screenSaverIndex } from '@/routes/admin/screen-saver-slides';
import { index as sectionsIndex } from '@/routes/admin/sections';
import { index as studentsIndex } from '@/routes/admin/students';
import { index as subjectsIndex } from '@/routes/admin/subjects';
import {
    index as teachingAssignmentsIndex,
    mine as myTeachingAssignments,
} from '@/routes/admin/teaching-assignments';
import { index as usersIndex } from '@/routes/admin/users';
import type { Auth, NavItem } from '@/types';

export function AppSidebar() {
    const { auth } = usePage<{ auth: Auth }>().props;

    const user = auth.user;

    const mainNavItems: NavItem[] = [
        ...(hasRole(user, 'admin')
            ? [
                  { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
                  {
                      title: 'Reports & Analytics',
                      href: reportsIndex(),
                      icon: ChartColumn,
                  },
                  { title: 'Manuals', href: manualsIndex(), icon: BookOpen },
                  {
                      title: 'Manual Categories',
                      href: manualCategoriesIndex(),
                      icon: Tags,
                  },
                  {
                      title: 'Announcements',
                      href: announcementsIndex(),
                      icon: Megaphone,
                  },
              ]
            : []),
        ...(hasRole(user, 'admin', 'registrar')
            ? [
                  {
                      title: 'Students',
                      href: studentsIndex(),
                      icon: GraduationCap,
                  },
              ]
            : []),
        ...(hasRole(user, 'admin', 'registrar', 'teacher')
            ? [{ title: 'Grades', href: gradesIndex(), icon: ClipboardList }]
            : []),
        ...(user.role === 'teacher'
            ? [
                  {
                      title: 'My Teaching Assignments',
                      href: myTeachingAssignments(),
                      icon: BookUser,
                  },
                  {
                      title: 'My Advisory Class',
                      href: myAdvisory(),
                      icon: School,
                  },
              ]
            : []),
        ...(hasRole(user, 'admin', 'registrar')
            ? [
                  {
                      title: 'Courses',
                      href: coursesIndex(),
                      icon: BookMarked,
                  },
                  {
                      title: 'Sections',
                      href: sectionsIndex(),
                      icon: LayoutList,
                  },
                  {
                      title: 'Subjects',
                      href: subjectsIndex(),
                      icon: Library,
                  },
                  {
                      title: 'Teaching Assignments',
                      href: teachingAssignmentsIndex(),
                      icon: BookUser,
                  },
                  {
                      title: 'Advisers',
                      href: advisoriesIndex(),
                      icon: School,
                  },
                  {
                      title: 'School Years',
                      href: schoolYearsIndex(),
                      icon: CalendarRange,
                  },
              ]
            : []),
        ...(hasRole(user, 'admin')
            ? [
                  {
                      title: 'Campus Map',
                      href: campusLocationsIndex(),
                      icon: MapPin,
                  },
                  {
                      title: 'Floor Plans',
                      href: floorPlansIndex(),
                      icon: DoorOpen,
                  },
                  {
                      title: 'School Directory',
                      href: directoryIndex(),
                      icon: Building2,
                  },
                  {
                      title: 'Chatbot FAQs',
                      href: chatbotFaqsIndex(),
                      icon: MessageCircleQuestion,
                  },
                  {
                      title: 'Screen Saver',
                      href: screenSaverIndex(),
                      icon: MonitorPlay,
                  },
                  {
                      title: 'Kiosk Colors',
                      href: kioskThemeEdit(),
                      icon: Palette,
                  },
              ]
            : []),
        ...(user.role === 'super_admin'
            ? [{ title: 'Users', href: usersIndex(), icon: Users }]
            : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
