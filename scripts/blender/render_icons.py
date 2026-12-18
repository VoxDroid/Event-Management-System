import bpy
import math
import os
from mathutils import Vector

OUT_DIR = os.path.abspath("public/assets/icons")
LOGO_ASSET = os.path.abspath("assets/icon/EMS_Icon.png")
os.makedirs(OUT_DIR, exist_ok=True)
os.makedirs(os.path.dirname(LOGO_ASSET), exist_ok=True)


def clear_scene():
    bpy.ops.wm.read_factory_settings(use_empty=True)


def setup_scene(res=128):
    scene = bpy.context.scene
    scene.render.engine = 'CYCLES'
    scene.cycles.device = 'CPU'
    scene.cycles.samples = 16
    scene.cycles.use_denoising = False
    scene.cycles.max_bounces = 1
    scene.render.resolution_x = res
    scene.render.resolution_y = res
    scene.render.resolution_percentage = 100
    scene.render.film_transparent = True
    scene.render.image_settings.file_format = 'PNG'
    scene.render.image_settings.color_mode = 'RGBA'
    scene.view_settings.view_transform = 'Standard'

    # Orthographic top-down camera
    cam_data = bpy.data.cameras.new("Cam")
    cam_data.type = 'ORTHO'
    cam_data.ortho_scale = 2.4
    cam_obj = bpy.data.objects.new("Cam", cam_data)
    scene.collection.objects.link(cam_obj)
    cam_obj.location = (0.0, 0.0, 5.0)
    cam_obj.rotation_euler = (0.0, 0.0, 0.0)
    scene.camera = cam_obj
    return scene


def make_emission_mat(name, rgba):
    mat = bpy.data.materials.new(name)
    mat.use_nodes = True
    nodes = mat.node_tree.nodes
    links = mat.node_tree.links
    nodes.clear()
    out = nodes.new("ShaderNodeOutputMaterial")
    em = nodes.new("ShaderNodeEmission")
    em.inputs["Color"].default_value = rgba
    em.inputs["Strength"].default_value = 1.0
    links.new(em.outputs["Emission"], out.inputs["Surface"])
    return mat


def add_poly_stroke(name, pts, closed=False, radius=0.068, mat=None, z=0.0):
    """Smooth 2D tube stroke in Blender with spherical end/corner caps."""
    curve_data = bpy.data.curves.new(name, type='CURVE')
    curve_data.dimensions = '3D'
    curve_data.bevel_depth = radius
    curve_data.bevel_resolution = 8
    curve_data.use_fill_caps = True

    spline = curve_data.splines.new('POLY')
    spline.points.add(len(pts) - 1)
    for i, (x, y) in enumerate(pts):
        spline.points[i].co = (x, y, z, 1.0)
    spline.use_cyclic_u = closed

    obj = bpy.data.objects.new(name, curve_data)
    bpy.context.scene.collection.objects.link(obj)
    if mat:
        obj.data.materials.append(mat)

    # Add smooth round joints at vertices for crisp 2D stroke joins
    for idx, (x, y) in enumerate(pts):
        bpy.ops.mesh.primitive_uv_sphere_add(segments=16, ring_count=8, radius=radius, location=(x, y, z))
        sp = bpy.context.active_object
        sp.name = f"{name}_cap_{idx}"
        if mat:
            sp.data.materials.append(mat)
    return obj


def add_circle_stroke(name, cx, cy, r, radius=0.068, mat=None, segs=40, start_deg=0, end_deg=360, closed=True, z=0.0):
    pts = []
    steps = segs if closed else segs + 1
    for i in range(steps):
        t = i / segs
        ang = math.radians(start_deg + t * (end_deg - start_deg))
        pts.append((cx + r * math.cos(ang), cy + r * math.sin(ang)))
    return add_poly_stroke(name, pts, closed=closed, radius=radius, mat=mat, z=z)


def add_filled_poly(name, pts, mat=None, z=-0.02):
    mesh = bpy.data.meshes.new(name)
    verts = [(x, y, z) for (x, y) in pts]
    faces = [list(range(len(verts)))]
    mesh.from_pydata(verts, [], faces)
    mesh.update()
    obj = bpy.data.objects.new(name, mesh)
    bpy.context.scene.collection.objects.link(obj)
    if mat:
        obj.data.materials.append(mat)
    return obj


def add_rounded_rect(name, x0, y0, x1, y1, cr=0.14, radius=0.068, mat=None, z=0.0):
    pts = []
    corners = [
        (x1 - cr, y1 - cr, 0, 90),
        (x0 + cr, y1 - cr, 90, 180),
        (x0 + cr, y0 + cr, 180, 270),
        (x1 - cr, y0 + cr, 270, 360),
    ]
    for cx, cy, a0, a1 in corners:
        for i in range(7):
            ang = math.radians(a0 + (a1 - a0) * (i / 6.0))
            pts.append((cx + cr * math.cos(ang), cy + cr * math.sin(ang)))
    return add_poly_stroke(name, pts, closed=True, radius=radius, mat=mat, z=z)


def render_ems_logo(out_paths):
    """Custom Blender 2D smooth-outline hexagonal monogram inspired by original EMS_Icon.png."""
    clear_scene()
    scene = setup_scene(res=512)
    scene.camera.data.ortho_scale = 2.45

    # Palette: Deep obsidian slate outline + warm parchment/ivory fill + subtle terracotta-copper accent star
    m_bg = make_emission_mat("LogoBg", (0.075, 0.095, 0.125, 1.0))      # #131820 deep slate
    m_ink = make_emission_mat("LogoInk", (0.945, 0.955, 0.970, 1.0))    # #F1F4F7 crisp off-white
    m_accent = make_emission_mat("LogoAccent", (0.85, 0.42, 0.22, 1.0)) # #D96B38 architectural copper

    # Outer hexagon (pointy-top, matching original EMS_Icon.png)
    R = 1.04
    hex_pts = []
    for i in range(6):
        ang = math.radians(90 + i * 60)
        hex_pts.append((R * math.cos(ang), R * math.sin(ang)))

    # Filled dark slate hexagon base
    add_filled_poly("HexBase", hex_pts, mat=m_bg, z=-0.05)

    # Smooth outer outline ring in crisp off-white & outer dark lip
    add_poly_stroke("HexOuterRim", hex_pts, closed=True, radius=0.068, mat=m_bg, z=-0.02)
    inner_hex = [(x * 0.89, y * 0.89) for (x, y) in hex_pts]
    add_poly_stroke("HexInnerOutline", inner_hex, closed=True, radius=0.048, mat=m_ink, z=0.02)

    # Left geometric 'E/S' interlocking bar (faithful to original monogram silhouette)
    left_bar = [
        (-0.08, 0.56),
        (-0.56, 0.28),
        (-0.56, -0.02),
        (-0.18, -0.02),
    ]
    add_poly_stroke("LeftUpper", left_bar, closed=False, radius=0.062, mat=m_ink, z=0.04)
    left_lower = [
        (-0.56, -0.02),
        (-0.56, -0.32),
        (-0.12, -0.58),
    ]
    add_poly_stroke("LeftLower", left_lower, closed=False, radius=0.062, mat=m_ink, z=0.04)

    # Right geometric 'H/M/S' interlocking bar (faithful to original monogram silhouette)
    right_upper = [
        (0.14, 0.56),
        (0.14, 0.02),
        (0.56, 0.02),
        (0.56, 0.30),
    ]
    add_poly_stroke("RightUpper", right_upper, closed=False, radius=0.062, mat=m_ink, z=0.04)
    right_lower = [
        (0.56, 0.02),
        (0.56, -0.30),
        (0.08, -0.58),
    ]
    add_poly_stroke("RightLower", right_lower, closed=False, radius=0.062, mat=m_ink, z=0.04)

    # Central 4-point architectural star / spark emblem (nod to the original central star cutout)
    star_r_out = 0.20
    star_r_in = 0.06
    star_pts = []
    for i in range(8):
        ang = math.radians(i * 45)
        rr = star_r_out if i % 2 == 0 else star_r_in
        star_pts.append((rr * math.cos(ang), rr * math.sin(ang)))
    add_filled_poly("CenterStar", star_pts, mat=m_accent, z=0.06)

    for path, res in out_paths:
        scene.render.resolution_x = res
        scene.render.resolution_y = res
        scene.render.filepath = path
        bpy.ops.render.render(write_still=True)


def render_ui_icon(name, draw_fn):
    clear_scene()
    scene = setup_scene(res=128)
    # Render pure white (#FFFFFF) smooth 2D outlines so CSS filter / mask-image / dark & light themes can tint cleanly
    mat = make_emission_mat("OutlineWhite", (0.96, 0.97, 0.98, 1.0))
    draw_fn(mat)
    scene.render.filepath = os.path.join(OUT_DIR, f"{name}.png")
    bpy.ops.render.render(write_still=True)


# --- 18 Custom In-App Smooth 2D Outline Icons ---
R = 0.068

def icon_home(m):
    add_poly_stroke("roof", [(-0.82, 0.05), (0.0, 0.80), (0.82, 0.05)], closed=False, radius=R, mat=m)
    add_poly_stroke("walls", [(-0.62, 0.18), (-0.62, -0.76), (0.62, -0.76), (0.62, 0.18)], closed=False, radius=R, mat=m)
    add_poly_stroke("door", [(-0.18, -0.76), (-0.18, -0.22), (0.18, -0.22), (0.18, -0.76)], closed=False, radius=R, mat=m)

def icon_calendar(m):
    add_rounded_rect("box", -0.76, -0.76, 0.76, 0.62, cr=0.14, radius=R, mat=m)
    add_poly_stroke("bar", [(-0.76, 0.22), (0.76, 0.22)], radius=R, mat=m)
    add_poly_stroke("p1", [(-0.36, 0.44), (-0.36, 0.82)], radius=R, mat=m)
    add_poly_stroke("p2", [(0.36, 0.44), (0.36, 0.82)], radius=R, mat=m)
    add_poly_stroke("d1", [(-0.36, -0.18), (-0.28, -0.18)], radius=R, mat=m)
    add_poly_stroke("d2", [(0.0, -0.18), (0.08, -0.18)], radius=R, mat=m)
    add_poly_stroke("d3", [(0.34, -0.18), (0.42, -0.18)], radius=R, mat=m)
    add_poly_stroke("d4", [(-0.36, -0.48), (-0.28, -0.48)], radius=R, mat=m)
    add_poly_stroke("d5", [(0.0, -0.48), (0.08, -0.48)], radius=R, mat=m)

def icon_plus(m):
    add_circle_stroke("ring", 0, 0, 0.80, radius=R, mat=m)
    add_poly_stroke("h", [(-0.38, 0.0), (0.38, 0.0)], radius=R, mat=m)
    add_poly_stroke("v", [(0.0, -0.38), (0.0, 0.38)], radius=R, mat=m)

def icon_list(m):
    for y in (0.48, 0.0, -0.48):
        add_poly_stroke(f"dot_{y}", [(-0.74, y), (-0.68, y)], radius=R, mat=m)
        add_poly_stroke(f"ln_{y}", [(-0.34, y), (0.76, y)], radius=R, mat=m)

def icon_shield(m):
    pts = [(0.0, 0.84), (0.72, 0.56), (0.66, -0.12), (0.0, -0.84), (-0.66, -0.12), (-0.72, 0.56)]
    add_poly_stroke("sh", pts, closed=True, radius=R, mat=m)
    add_poly_stroke("chk", [(-0.28, 0.0), (-0.06, -0.24), (0.34, 0.24)], radius=R, mat=m)

def icon_search(m):
    add_circle_stroke("lens", -0.14, 0.14, 0.56, radius=R, mat=m)
    add_poly_stroke("handle", [(0.28, -0.28), (0.78, -0.78)], radius=R, mat=m)

def icon_user(m):
    add_circle_stroke("head", 0.0, 0.38, 0.34, radius=R, mat=m)
    add_circle_stroke("body", 0.0, -0.82, 0.68, radius=R, mat=m, start_deg=20, end_deg=160, closed=False)

def icon_logout(m):
    add_poly_stroke("frame", [(0.05, 0.74), (-0.68, 0.74), (-0.68, -0.74), (0.05, -0.74)], radius=R, mat=m)
    add_poly_stroke("shaft", [(-0.18, 0.0), (0.74, 0.0)], radius=R, mat=m)
    add_poly_stroke("tip", [(0.42, 0.34), (0.74, 0.0), (0.42, -0.34)], radius=R, mat=m)

def icon_login(m):
    add_poly_stroke("frame", [(-0.05, 0.74), (0.68, 0.74), (0.68, -0.74), (-0.05, -0.74)], radius=R, mat=m)
    add_poly_stroke("shaft", [(-0.74, 0.0), (0.24, 0.0)], radius=R, mat=m)
    add_poly_stroke("tip", [(-0.08, 0.34), (0.24, 0.0), (-0.08, -0.34)], radius=R, mat=m)

def icon_check(m):
    add_circle_stroke("ring", 0, 0, 0.80, radius=R, mat=m)
    add_poly_stroke("chk", [(-0.34, -0.02), (-0.08, -0.28), (0.38, 0.28)], radius=R, mat=m)

def icon_close(m):
    add_circle_stroke("ring", 0, 0, 0.80, radius=R, mat=m)
    add_poly_stroke("x1", [(-0.30, 0.30), (0.30, -0.30)], radius=R, mat=m)
    add_poly_stroke("x2", [(-0.30, -0.30), (0.30, 0.30)], radius=R, mat=m)

def icon_clock(m):
    add_circle_stroke("face", 0, 0, 0.80, radius=R, mat=m)
    add_poly_stroke("hands", [(0.0, 0.44), (0.0, 0.0), (0.36, -0.20)], radius=R, mat=m)

def icon_building(m):
    add_rounded_rect("tower", -0.58, -0.78, 0.58, 0.80, cr=0.10, radius=R, mat=m)
    add_poly_stroke("base", [(-0.82, -0.78), (0.82, -0.78)], radius=R, mat=m)
    for y in (0.42, 0.08, -0.26):
        add_poly_stroke(f"w1_{y}", [(-0.28, y), (-0.16, y)], radius=R, mat=m)
        add_poly_stroke(f"w2_{y}", [(0.16, y), (0.28, y)], radius=R, mat=m)

def icon_comment(m):
    pts = [(-0.74, 0.66), (0.74, 0.66), (0.74, -0.34), (-0.14, -0.34), (-0.58, -0.76), (-0.50, -0.34), (-0.74, -0.34)]
    add_poly_stroke("bubble", pts, closed=True, radius=R, mat=m)
    add_poly_stroke("l1", [(-0.42, 0.26), (0.42, 0.26)], radius=R, mat=m)
    add_poly_stroke("l2", [(-0.42, -0.02), (0.18, -0.02)], radius=R, mat=m)

def icon_thumb_up(m):
    add_poly_stroke("cuff", [(-0.76, -0.66), (-0.42, -0.66), (-0.42, 0.14), (-0.76, 0.14)], closed=True, radius=R, mat=m)
    add_poly_stroke("hand", [(-0.42, 0.10), (-0.10, 0.72), (0.14, 0.64), (0.06, 0.18), (0.68, 0.18), (0.58, -0.66), (-0.42, -0.66)], closed=False, radius=R, mat=m)

def icon_thumb_down(m):
    add_poly_stroke("cuff", [(-0.76, 0.66), (-0.42, 0.66), (-0.42, -0.14), (-0.76, -0.14)], closed=True, radius=R, mat=m)
    add_poly_stroke("hand", [(-0.42, -0.10), (-0.10, -0.72), (0.14, -0.64), (0.06, -0.18), (0.68, -0.18), (0.58, 0.66), (-0.42, 0.66)], closed=False, radius=R, mat=m)

def icon_database(m):
    # Top ellipse
    pts_top = [(0.68 * math.cos(math.radians(a)), 0.54 + 0.24 * math.sin(math.radians(a))) for a in range(0, 360, 15)]
    add_poly_stroke("top", pts_top, closed=True, radius=R, mat=m)
    # Sides
    add_poly_stroke("sl", [(-0.68, 0.54), (-0.68, -0.54)], radius=R, mat=m)
    add_poly_stroke("sr", [(0.68, 0.54), (0.68, -0.54)], radius=R, mat=m)
    # Mid & bottom arcs
    pts_mid = [(0.68 * math.cos(math.radians(a)), 0.0 + 0.22 * math.sin(math.radians(a))) for a in range(180, 361, 15)]
    add_poly_stroke("mid", pts_mid, closed=False, radius=R, mat=m)
    pts_bot = [(0.68 * math.cos(math.radians(a)), -0.54 + 0.22 * math.sin(math.radians(a))) for a in range(180, 361, 15)]
    add_poly_stroke("bot", pts_bot, closed=False, radius=R, mat=m)

def icon_theme(m):
    add_circle_stroke("ring", 0, 0, 0.78, radius=R, mat=m)
    add_poly_stroke("split", [(0.0, 0.78), (0.0, -0.78)], radius=R, mat=m)
    for y in (0.36, 0.0, -0.36):
        add_poly_stroke(f"hatch_{y}", [(0.04, y), (0.58, y)], radius=R, mat=m)


if __name__ == "__main__":
    render_ems_logo([
        (LOGO_ASSET, 512),
        (os.path.join(OUT_DIR, "ems-logo.png"), 256),
    ])
    icons = {
        "home": icon_home,
        "calendar": icon_calendar,
        "plus": icon_plus,
        "list": icon_list,
        "shield": icon_shield,
        "search": icon_search,
        "user": icon_user,
        "logout": icon_logout,
        "login": icon_login,
        "check": icon_check,
        "close": icon_close,
        "clock": icon_clock,
        "building": icon_building,
        "comment": icon_comment,
        "thumb-up": icon_thumb_up,
        "thumb-down": icon_thumb_down,
        "database": icon_database,
        "theme": icon_theme,
    }
    for nm, fn in icons.items():
        render_ui_icon(nm, fn)
    print(f"Rendered logo + {len(icons)} custom Blender 2D outline icons.")
